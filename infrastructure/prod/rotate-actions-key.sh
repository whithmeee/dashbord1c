#!/bin/sh
set -eu

DEPLOY_USER=deploy
SSH_DIRECTORY="/home/$DEPLOY_USER/.ssh"
AUTHORIZED_KEYS="$SSH_DIRECTORY/authorized_keys"

if ! id "$DEPLOY_USER" >/dev/null 2>&1 || [ ! -f "$AUTHORIZED_KEYS" ]; then
    echo "The deploy user or authorized_keys file is missing." >&2
    exit 1
fi

KEY_FILE=$(mktemp)
UPDATED_KEYS=$(mktemp "$SSH_DIRECTORY/.authorized_keys.XXXXXX")
trap 'rm -f "$KEY_FILE" "$UPDATED_KEYS"' EXIT
trap 'exit 1' HUP INT TERM

cat > "$KEY_FILE"

if [ "$(wc -l < "$KEY_FILE" | tr -d '[:space:]')" -ne 1 ] ||
    ! grep -Eq '^ssh-ed25519 [A-Za-z0-9+/=]+ zalupa1c-actions-[0-9]{8}$' "$KEY_FILE"; then
    echo "The supplied key is not a dated zalupa1c Actions key." >&2
    exit 1
fi

awk '$NF !~ /^zalupa1c-actions/ { print }' "$AUTHORIZED_KEYS" > "$UPDATED_KEYS"
cat "$KEY_FILE" >> "$UPDATED_KEYS"
chown "$DEPLOY_USER:$DEPLOY_USER" "$UPDATED_KEYS"
chmod 600 "$UPDATED_KEYS"
mv "$UPDATED_KEYS" "$AUTHORIZED_KEYS"

echo "Updated the deploy user's Actions key."
