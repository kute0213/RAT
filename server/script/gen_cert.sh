#!/usr/bin/env bash
# 【杂物脚本】生成自签名证书，仅用于本地/内网测试，不被应用调用。
# 用法：bash script/gen_cert.sh [域名或IP]
set -euo pipefail

NAME="${1:-localhost}"
DIR="$(cd "$(dirname "$0")" && pwd)/certs"
mkdir -p "$DIR"

openssl req -x509 -newkey rsa:2048 -nodes -days 365 \
  -keyout "$DIR/server.key" \
  -out "$DIR/server.crt" \
  -subj "/C=CN/ST=Lab/L=Lab/O=RatBridge/CN=${NAME}" \
  -addext "subjectAltName=DNS:${NAME},DNS:localhost,IP:127.0.0.1"

echo "证书已生成："
echo "  $DIR/server.crt"
echo "  $DIR/server.key"
echo "提示：certs/ 已在 .gitignore 中忽略，请勿提交私钥。"
