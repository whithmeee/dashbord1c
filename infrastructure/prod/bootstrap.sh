#!/bin/sh
set -eu

REPOSITORY="${1:?repository ssh url is required}"
TARGET=/opt/zalupa1c
DEPLOY_USER=deploy

apt-get update
apt-get install -y ca-certificates curl git ufw

if ! command -v docker >/dev/null 2>&1; then
    curl -fsSL https://get.docker.com | sh
fi

id "$DEPLOY_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos "" "$DEPLOY_USER"
usermod -aG docker "$DEPLOY_USER"

install -d -m 700 -o "$DEPLOY_USER" -g "$DEPLOY_USER" "/home/$DEPLOY_USER/.ssh"

if [ ! -f "/home/$DEPLOY_USER/.ssh/repository_key" ]; then
    su - "$DEPLOY_USER" -c "ssh-keygen -t ed25519 -N '' -C zalupa1c-repository -f ~/.ssh/repository_key"
fi

printf 'Host github.com\n    IdentityFile ~/.ssh/repository_key\n    IdentitiesOnly yes\n    StrictHostKeyChecking accept-new\n' > "/home/$DEPLOY_USER/.ssh/config"
chown "$DEPLOY_USER:$DEPLOY_USER" "/home/$DEPLOY_USER/.ssh/config"
chmod 600 "/home/$DEPLOY_USER/.ssh/config"

ufw allow 22/tcp
ufw allow 80/tcp
ufw --force enable

install -d -o "$DEPLOY_USER" -g "$DEPLOY_USER" "$TARGET"

echo "Add this key to the repository as a read-only deploy key:"
cat "/home/$DEPLOY_USER/.ssh/repository_key.pub"

if [ ! -d "$TARGET/.git" ]; then
    su - "$DEPLOY_USER" -c "git clone $REPOSITORY $TARGET" || echo "Clone after the deploy key is added: git clone $REPOSITORY $TARGET"
fi
