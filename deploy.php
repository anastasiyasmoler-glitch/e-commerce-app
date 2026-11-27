<?php

namespace Deployer;

require 'recipe/common.php';

// Laptop: composer install && source .env.deploy && vendor/bin/dep deploy production
// First time on VM: vendor/bin/dep deploy:setup production  (creates shared/ + releases/)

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

desc('Copy shared .env into current release (Docker bind mounts cannot use Deployer symlinks)');
task('app:materialize:env', function (): void {
    foreach (get('shared_files') as $relative) {
        $shared = '{{deploy_path}}/shared/'.$relative;
        $current = '{{deploy_path}}/current/'.$relative;

        run(<<<BASH
set -e
if [ ! -f "{$shared}" ]; then
  echo "Skip {$relative}: missing {$shared}" >&2
  exit 0
fi
if [ -L "{$current}" ] || [ ! -f "{$current}" ]; then
  rm -f "{$current}"
  cp "{$shared}" "{$current}"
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

desc('Build and start full stack from current release');
task('app:docker:up', function (): void {
    cd('{{deploy_path}}/current');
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

desc('Deploy monorepo with Docker Compose');
// deploy:prepare already runs lock, release, update_code, shared, writable — do not repeat.
task('deploy', [
    'deploy:prepare',
    'deploy:symlink',
    'app:materialize:env',
    'app:docker:network',
    'app:docker:up',
    'app:smoke',
    'deploy:unlock',
    'deploy:cleanup',
    'deploy:success',
]);

after('deploy:failed', 'deploy:unlock');
