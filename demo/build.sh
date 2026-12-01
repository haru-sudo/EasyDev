#!/usr/bin/env bash
# Build the GitHub Pages demo into _site/ (called by .github/workflows/pages.yml).
#   bash demo/build.sh
#   → check it with: python3 -m http.server -d _site 8001  and open http://localhost:8001/
#
# The demo is the UI (web/) built with `--mode demo`. The API is simulated in the browser
# (web/src/demo/demo.ts) and examples/web-app is used as the repository.
set -euo pipefail
cd "$(dirname "$0")/.."
rm -rf _site
(cd web && { [ -d node_modules ] || npm ci; } && npx vite build --mode demo --outDir ../_site --emptyOutDir)
mkdir -p _site/demo
tar -czf _site/demo/repo.tar.gz --transform 's,^\./,site-demo/,' -C examples/web-app .
python3 - <<'PY'
p = '_site/index.html'
s = open(p, encoding='utf-8').read()
s = s.replace('<title>EasyDev</title>', '<title>EasyDev demo</title>', 1)
open(p, 'w', encoding='utf-8').write(s)
PY
touch _site/.nojekyll
echo "built _site/"
