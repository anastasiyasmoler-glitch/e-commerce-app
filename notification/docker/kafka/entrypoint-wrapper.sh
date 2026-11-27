#!/bin/sh
set -eu

PASSWORD="${KAFKA_SASL_PASSWORD:-local-kafka-sasl-password}"
CONFIG_DIR="${KAFKA_SASL_CONFIG_DIR:-/opt/kafka-sasl-config}"

sed "s/__SASL_PASSWORD__/${PASSWORD}/g" "${CONFIG_DIR}/kafka_jaas.conf.tpl" > /tmp/kafka_jaas.conf
sed "s/__SASL_PASSWORD__/${PASSWORD}/g" "${CONFIG_DIR}/client.properties.tpl" > /tmp/kafka_client.properties

export KAFKA_OPTS="-Djava.security.auth.login.config=/tmp/kafka_jaas.conf"

exec /__cacert_entrypoint.sh /etc/kafka/docker/run "$@"