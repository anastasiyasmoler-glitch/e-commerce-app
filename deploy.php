<?php

namespace Deployer;

require 'recipe/common.php';

// Laptop: composer install && set -a && source .env.deploy && set +a && vendor/bin/dep deploy production
// First time on VM: vendor/bin/dep deploy:setup production  (creates shared/ + releases/)
// With COMPOSE_USE_GHCR=1, export GHCR_IMAGE_* in .env.deploy — app:docker:up forwards them to fullstack.sh.

set('application', 'e-commerce-app');
set('keep_releases', 3);
set('git_tty', true);
set('ssh_multiplexing', true);

set('repository', function (): string {
    $repo = getenv('DEPLOY_REPOSITORY') ?: '';

    if ($repo !== '') {
        return $repo;
    }

    throw new \RuntimeException(
        'Set DEPLOY_REPOSITORY (SSH URL the VM can clone), e.g. git@github.com:org/e-commerce-app.git'
    );
});

set('branch', getenv('DEPLOY_BRANCH') ?: 'main');

set('shared_files', [
    'auth/.env',
    'notification/.env',
    'catalog/.env',
    'order/.env',
    'search/.env',
    'analytics/.env',
    'recommendation/.env',
]);

set('writable_dirs', []);
set('writable_mode', 'skip');

set('composer_action', 'install');

host('production')
    ->setHostname(getenv('DEPLOY_HOST') ?: '127.0.0.1')
    ->setRemoteUser(getenv('DEPLOY_USER') ?: 'ubuntu')
    ->setDeployPath(getenv('DEPLOY_PATH') ?: '~/e-commerce-app');

desc('Refuse deploy without release overlay (bind-mount dev compose keeps stale code)');
task('app:deploy:guard', function (): void {
    $release = getenv('COMPOSE_RELEASE') ?: '1';
    if ($release !== '1') {
        throw new \RuntimeException(
            'Set COMPOSE_RELEASE=1 for VM deploy (docker-compose.release.yml + force-recreate in fullstack.sh).'
        );
    }
});

desc('Reject shared .env with APP_DEBUG or empty release secrets (COMPOSE_RELEASE=1)');
task('app:deploy:validate-env', function (): void {
    if ((getenv('COMPOSE_RELEASE') ?: '1') !== '1') {
        return;
    }

    $requiredKeys = [
        'auth/.env' => ['JWT_SECRET', 'GATEWAY_TRUST_SECRET', 'KAFKA_SASL_PASSWORD', 'MAIL_HOST', 'TRUSTED_PROXIES'],
        'notification/.env' => ['GATEWAY_TRUST_SECRET', 'KAFKA_SASL_PASSWORD', 'TRUSTED_PROXIES'],
        'catalog/.env' => ['GATEWAY_TRUST_SECRET', 'KAFKA_SASL_PASSWORD', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'TRUSTED_PROXIES'],
        'order/.env' => ['GATEWAY_TRUST_SECRET', 'KAFKA_SASL_PASSWORD', 'STRIPE_PUBLISHABLE', 'STRIPE_SECRET', 'STRIPE_WEBHOOK_SECRET', 'TRUSTED_PROXIES'],
        'analytics/.env' => ['GATEWAY_TRUST_SECRET', 'KAFKA_SASL_PASSWORD', 'CLICKHOUSE_PASSWORD', 'TRUSTED_PROXIES'],
        'recommendation/.env' => ['GATEWAY_TRUST_SECRET', 'KAFKA_SASL_PASSWORD', 'GEMINI_API_KEY', 'TRUSTED_PROXIES'],
        'search/.env' => ['KAFKA_SASL_PASSWORD'],
    ];

    foreach ($requiredKeys as $relative => $keys) {
        $shared = '{{deploy_path}}/shared/'.$relative;
        $keyChecks = '';
        foreach ($keys as $key) {
            $keyChecks .= <<<BASH

line=\$(grep -E "^{$key}=" "\$file" | tail -1 || true)
if [ -z "\$line" ]; then
  echo "Missing {$key} in \$file" >&2
  exit 1
fi
val=\$(printf '%s' "\$line" | sed 's/^[^=]*=//')
val=\$(printf '%s' "\$val" | sed -e 's/^["'"'"']//' -e 's/["'"'"']$//')
if [ -z "\$val" ]; then
  echo "Empty {$key} in \$file" >&2
  exit 1
fi
if [ "{$key}" = TRUSTED_PROXIES ] && [ "\$val" = '*' ]; then
  echo "TRUSTED_PROXIES must not be * in \$file" >&2
  exit 1
fi
if [ "{$key}" = JWT_SECRET ]; then
  case "\$val" in
    *change-me*|*local-dev-jwt-secret*)
      echo "JWT_SECRET must not use dev placeholders in \$file" >&2
      exit 1
      ;;
  esac
  if [ "\$(printf '%s' "\$val" | wc -c)" -lt 32 ]; then
    echo "JWT_SECRET must be at least 32 characters in \$file" >&2
    exit 1
  fi
fi
BASH;
        }

        run(<<<BASH
set -eu
file="{$shared}"
if [ ! -f "\$file" ]; then
  exit 0
fi
if grep -qiE '^APP_DEBUG=(true|1)([[:space:]]|\$)' "\$file"; then
  echo "APP_DEBUG must be false in \$file for COMPOSE_RELEASE=1" >&2
  exit 1
fi{$keyChecks}
BASH);
    }
});

desc('Copy shared .env into the pending release (Docker bind mounts cannot use Deployer symlinks)');
task('app:materialize:env', function (): void {
    foreach (get('shared_files') as $relative) {
        $shared = '{{deploy_path}}/shared/'.$relative;
        $release = '{{release_path}}/'.$relative;

        run(<<<BASH
set -e
if [ ! -f "{$shared}" ]; then
  echo "Skip {$relative}: missing {$shared}" >&2
  exit 0
fi
if [ -L "{$release}" ] || [ ! -f "{$release}" ]; then
  rm -f "{$release}"
  cp "{$shared}" "{$release}"
fi
BASH);
    }
});

desc('Ensure Docker network exists');
task('app:docker:network', function (): void {
    run('docker network inspect microservices-net >/dev/null 2>&1 || docker network create microservices-net');
});

desc('Smoke-check gateway HTTPS after stack is up');
task('app:smoke', function (): void {
    cd('{{deploy_path}}/current');
    run('chmod +x scripts/smoke-gateway.sh');
    $url = getenv('SMOKE_GATEWAY_URL') ?: 'https://localhost';
    $extra = 'GATEWAY_URL='.escapeshellarg($url);
  foreach (['SMOKE_MAX_TIME', 'SMOKE_CURL'] as $var) {
        $value = getenv($var);
        if (is_string($value) && $value !== '') {
            $extra .= ' '.$var.'='.escapeshellarg($value);
        }
    }
    run("{$extra} ./scripts/smoke-gateway.sh", [
        'timeout' => (int) (getenv('SMOKE_MAX_TIME') ?: 30) + 30,
    ]);
});

desc('Build and start full stack from the pending release (before current symlink switches)');
task('app:docker:up', function (): void {
    cd('{{release_path}}');
    run('chmod +x scripts/fullstack.sh');
    $noBuild = getenv('FULLSTACK_NO_BUILD') ?: '0';
    $useGhcr = getenv('COMPOSE_USE_GHCR') ?: '0';
    $useRelease = getenv('COMPOSE_RELEASE') ?: '1';
    $env = "FULLSTACK_NO_BUILD={$noBuild} COMPOSE_USE_GHCR={$useGhcr} COMPOSE_RELEASE={$useRelease}";
    foreach ([
        'GHCR_IMAGE_AUTH',
        'GHCR_IMAGE_CATALOG',
        'GHCR_IMAGE_ORDER',
        'GHCR_IMAGE_NOTIFICATION',
        'GHCR_IMAGE_SEARCH',
        'GHCR_IMAGE_ANALYTICS',
        'GHCR_IMAGE_RECOMMENDATION',
        'GHCR_IMAGE_STOREFRONT',
        'GHCR_IMAGE_ADMIN',
    ] as $var) {
        $value = getenv($var);
        if (is_string($value) && $value !== '') {
            $env .= ' '.$var.'='.escapeshellarg($value);
        }
    }
    // First fullstack build can take 30+ minutes; disable Deployer SSH timeout.
    run("{$env} ./scripts/fullstack.sh up", [
        'timeout' => 0,
        'idle_timeout' => 0,
    ]);
});

desc('Remove old releases (Docker bind mounts may leave root-owned bootstrap/cache)');
task('deploy:cleanup', function (): void {
    $releases = get('releases_list');
    $keep = (int) get('keep_releases');

    if (! is_array($releases) || $releases === []) {
        return;
    }

    $sorted = $releases;
    sort($sorted, SORT_NATURAL);
    $toDelete = array_slice($sorted, 0, max(0, count($sorted) - $keep));

    foreach ($toDelete as $release) {
        $name = basename((string) $release);
        if ($name === '' || $name === '.' || $name === '..') {
            continue;
        }

        $parent = '{{deploy_path}}/releases';
        run(<<<BASH
set -eu
target="{$parent}/{$name}"
if [ ! -e "\$target" ]; then
  exit 0
fi
if docker info >/dev/null 2>&1; then
  docker run --rm -v "{$parent}:/releases:rw" alpine:3.20 rm -rf "/releases/{$name}"
else
  chmod -R u+w "\$target" 2>/dev/null || true
  rm -rf "\$target"
fi
BASH);
    }
});

desc('Deploy monorepo with Docker Compose');
// deploy:prepare creates {{release_path}} before this hook list runs.
// app:docker:up uses {{release_path}} so bind mounts see the new checkout; deploy:symlink switches current after up; app:smoke exercises current.
task('deploy', [
    'deploy:prepare',
    'app:deploy:guard',
    'app:deploy:validate-env',
    'app:materialize:env',
    'app:docker:network',
    'app:docker:up',
    'deploy:symlink',
    'app:smoke',
    'deploy:unlock',
    'deploy:cleanup',
    'deploy:success',
]);

after('deploy:failed', 'deploy:unlock');
