#!/bin/sh
set -eu
umask 077

state=/var/lib/zalupa1c-mail
config="$state/config"
account=support@assistent-ai.online
domain=assistent-ai.online
selector=mail
image=ghcr.io/docker-mailserver/docker-mailserver:17.0.0

install -d -m 0700 "$state" "$config"

if [ ! -s "$state/mailbox-password" ]; then
    openssl rand -hex 32 > "$state/mailbox-password"
fi

if [ ! -s "$config/postfix-accounts.cf" ]; then
    hash=$(openssl passwd -6 -stdin < "$state/mailbox-password")
    printf '%s|{SHA512-CRYPT}%s\n' "$account" "$hash" > "$config/postfix-accounts.cf"
fi

if [ ! -s "$config/postfix-virtual.cf" ]; then
    printf 'postmaster@%s %s\nabuse@%s %s\n' "$domain" "$account" "$domain" "$account" > "$config/postfix-virtual.cf"
fi

key="$config/opendkim/keys/$domain/$selector.private"
if [ ! -s "$key" ]; then
    docker run --rm --network none --hostname "mail.$domain" --env ENABLE_OPENDKIM=1 \
        --volume "$config:/tmp/docker-mailserver" --entrypoint setup \
        "$image" config dkim keysize 2048 selector "$selector" domain "$domain"
fi

public_key=$(openssl pkey -in "$key" -pubout -outform DER | openssl base64 -A)
test -n "$public_key"
printf 'DKIM host: %s._domainkey\nDKIM value: v=DKIM1; k=rsa; p=%s\n' "$selector" "$public_key"
