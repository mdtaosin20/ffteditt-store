#!/bin/bash
# 🛡️ FFT Pahara — installs the watchman on an Ubuntu VPS. Run as root:
#   curl -fsSL https://ffteditt.store/pahara/vps-install.sh | bash -s -- <VPS key from the admin panel>
# Running it again updates the program and keeps its keys.
set -e
KEY="$1"
SITE="https://ffteditt.store"
if [ -z "$KEY" ]; then echo "❌ The VPS key is missing. Copy the whole command from Admin panel → 🛡️ Pahara."; exit 1; fi
if [ "$(id -u)" != "0" ]; then echo "❌ Run it as root."; exit 1; fi

echo "📦 1/4 Node.js + ffmpeg ..."
export DEBIAN_FRONTEND=noninteractive
if ! command -v node >/dev/null 2>&1 || ! command -v npm >/dev/null 2>&1 || ! command -v ffmpeg >/dev/null 2>&1; then apt-get update -y >/dev/null; apt-get install -y nodejs npm ffmpeg >/dev/null; fi
node -e 'if (+process.versions.node.split(".")[0] < 18) { console.log("❌ Node.js is too old: " + process.version); process.exit(1); }'

echo "👤 2/4 its own user and folder ..."
id pahara >/dev/null 2>&1 || useradd --system --home /opt/pahara --shell /usr/sbin/nologin pahara
mkdir -p /opt/pahara/tmp /opt/pahara/backups
curl -fsSL "$SITE/pahara/vps/pahara.js" -o /opt/pahara/pahara.js
printf '{"site":"%s","token":"%s"}\n' "$SITE" "$KEY" > /opt/pahara/config.json
cd /opt/pahara
[ -f package.json ] || echo '{"name":"fft-pahara","private":true}' > package.json
echo "📦 3/4 web-push ..."
npm install --omit=dev --no-audit --no-fund --loglevel=error web-push@3 >/dev/null
chown -R pahara:pahara /opt/pahara
chmod 600 /opt/pahara/config.json
chmod 700 /opt/pahara/backups

echo "⚙️ 4/4 the service ..."
cat > /etc/systemd/system/pahara.service <<'EOF'
[Unit]
Description=FFT Pahara watchman
After=network-online.target
Wants=network-online.target

[Service]
User=pahara
WorkingDirectory=/opt/pahara
ExecStart=/usr/bin/env node /opt/pahara/pahara.js
Restart=always
RestartSec=10
NoNewPrivileges=true
ProtectSystem=strict
ReadWritePaths=/opt/pahara
PrivateTmp=true

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable pahara >/dev/null 2>&1
systemctl restart pahara
sleep 4
if systemctl is-active --quiet pahara; then
  echo "✅ FFT Pahara is running. (see: journalctl -u pahara -n 20)"
  echo "   backups: ls -lh /opt/pahara/backups"
else
  echo "❌ It did not start:"; journalctl -u pahara -n 20 --no-pager; exit 1
fi
