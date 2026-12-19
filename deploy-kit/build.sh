#!/usr/bin/env bash
# Assembles ./deploy: the Flutter web app at the root, the API at api/, Laravel in server/.
# Usage: deploy-kit/build.sh   (from the repository root; needs flutter, php and composer)
set -euo pipefail
cd "$(dirname "$0")/.."
BASE_HREF="${BASE_HREF:-/mrarch/}"

rm -rf deploy
mkdir -p deploy/api deploy/server

(cd app && flutter pub get && flutter build web --release --no-web-resources-cdn --base-href "$BASE_HREF")
cp -r app/build/web/. deploy/
# Version the app code URL so browsers never keep running an old release.
v=$(sha256sum deploy/main.dart.js | cut -c1-10)
sed -i "s/\"main\.dart\.js\"/\"main.dart.js?v=$v\"/g" deploy/flutter_bootstrap.js
grep -q "main.dart.js?v=$v" deploy/flutter_bootstrap.js || { echo "Could not version main.dart.js in flutter_bootstrap.js"; exit 1; }
# Pre-compressed copies of the big files (served by .htaccess); drop debug symbol maps.
find deploy -maxdepth 3 -not -path 'deploy/server/*' -not -path 'deploy/api/*' \( -name '*.js.map' -o -name '*.symbols' \) -delete
find deploy -maxdepth 3 -not -path 'deploy/server/*' -not -path 'deploy/api/*' -type f \( -name '*.js' -o -name '*.wasm' -o -name '*.otf' -o -name '*.ttf' -o -name 'NOTICES' -o -name '*.json' \) -size +10k -exec gzip -9 -k -f {} \;

tar -C backend -cf - \
  --exclude='./vendor' --exclude='./node_modules' --exclude='./tests' --exclude='./public' \
  --exclude='./.env' --exclude='./.env.*' --exclude='./database/*.sqlite' \
  --exclude='./storage/logs/*' --exclude='./storage/app/*' --exclude='./storage/framework/*' \
  --exclude='./bootstrap/cache/*.php' --exclude='./package.json' --exclude='./vite.config.js' \
  --exclude='./phpunit.xml' --exclude='./.phpunit*' --exclude='./resources/js' --exclude='./resources/css' \
  --exclude='.gitignore' --exclude='.gitattributes' --exclude='.editorconfig' . | tar -C deploy/server -xf -
(cd deploy/server && composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction --no-progress)
# Fewer files means a faster FTP upload: drop VCS folders, package tests and docs from vendor.
find deploy/server/vendor -depth -type d \( -name .git -o -name tests -o -name docs -o -name .github \) -exec rm -rf {} +
find deploy/server -maxdepth 1 -type f \( -name '*.md' \) -delete

# FTP uploads skip empty folders, so give each writable folder a file.
for d in storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
  mkdir -p "deploy/server/$d" && touch "deploy/server/$d/.keep"
done

cp deploy-kit/root.htaccess deploy/.htaccess
cp deploy-kit/api.htaccess deploy/api/.htaccess
cp deploy-kit/api-index.php deploy/api/index.php
cp deploy-kit/deny.htaccess deploy/server/.htaccess
echo "deploy/ is ready"
