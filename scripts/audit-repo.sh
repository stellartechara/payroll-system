#!/usr/bin/env bash
# Pemeriksaan keamanan repositori sebelum dipublikasikan.
# Hanya membaca: tidak mengubah berkas maupun riwayat git.
set -u
cd "$(git rev-parse --show-toplevel)" || exit 1

problems=0
section() { printf '\n== %s\n' "$1"; }
ok()      { printf '  [ok] %s\n' "$1"; }
info()    { printf '  [..] %s\n' "$1"; }
flag()    { printf '  [!!] %s\n' "$1"; problems=$((problems + 1)); }
show()    { sed 's/^/        /'; }

SELF=':!scripts/audit-repo.sh'
LOCKS=':!composer.lock'
NPMLOCK=':!package-lock.json'

section "1. Berkas .env yang dilacak git"
found=$(git ls-files | grep -E '(^|/)\.env(\..+)?$' | grep -vE '\.env\.example$')
if [ -n "$found" ]; then flag "Berkas ini dilacak git:"; echo "$found" | show; else ok "tidak ada"; fi

section "2. Apakah .env pernah masuk riwayat git"
found=$(git log --all --name-only --format= 2>/dev/null | grep -E '(^|/)\.env(\..+)?$' | grep -vE '\.env\.example$' | sort -u)
if [ -n "$found" ]; then flag "Pernah ada di riwayat:"; echo "$found" | show; else ok "tidak pernah"; fi

section "3. Pola rahasia (kunci aplikasi, kata sandi, token, hash)"
pattern='APP_KEY=base64:[A-Za-z0-9+/=]{20,}|-----BEGIN [A-Z ]*PRIVATE KEY-----|ghp_[A-Za-z0-9]{30,}|AKIA[0-9A-Z]{16}|\$2y\$[0-9]{2}\$[./A-Za-z0-9]{50,}|(DB_PASSWORD|MAIL_PASSWORD|AWS_SECRET_ACCESS_KEY)=[^[:space:]#]+'
found=$(git grep -nIE "$pattern" -- . "$SELF" "$LOCKS" "$NPMLOCK" 2>/dev/null \
  | grep -vE '=(null|""|'"''"')[[:space:]]*$' | sed 's/=.*/=[disamarkan]/')
if [ -n "$found" ]; then flag "Ditemukan di berkas yang dilacak (nilai disamarkan):"; echo "$found" | show; else ok "tidak ditemukan di berkas saat ini"; fi
histlines=$(git log --all -p -- . "$SELF" "$LOCKS" "$NPMLOCK" 2>/dev/null | grep -E '^\+' | grep -E "$pattern" \
  | grep -vE '=(null|""|'"''"')[[:space:]]*$' | sed 's/=.*/=[disamarkan]/' | sort | uniq -c)
if [ -n "$histlines" ]; then flag "Ditemukan di RIWAYAT git (nilai disamarkan, jumlah kemunculan di kiri):"; echo "$histlines" | show; else ok "bersih di riwayat"; fi

section "4. Alamat email di berkas yang dilacak (periksa manual)"
found=$(git grep -nIoE '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}' -- . "$LOCKS" "$NPMLOCK" 2>/dev/null \
  | sort -u | grep -viE '@(contoh|example)\.(test|com|org)$|noreply|@localhost$')
if [ -n "$found" ]; then flag "Email selain domain contoh. Pastikan bukan data asli:"; echo "$found" | show; else ok "hanya domain contoh"; fi

section "5. Angka 16 digit di luar folder tests (mirip NIK)"
found=$(git grep -nIE '(^|[^0-9])[0-9]{16}([^0-9]|$)' -- . ':!tests' "$LOCKS" "$NPMLOCK" ':!database/data/ter_rates.csv' 2>/dev/null | cut -c1-110)
if [ -n "$found" ]; then flag "Periksa apakah ini data asli:"; echo "$found" | show; else ok "tidak ada"; fi
info "Angka di folder tests/ wajib fiktif. Cek manual: git grep -nE '[0-9]{16}' -- tests | head"

section "6. Berkas besar, basis data, dan arsip yang dilacak"
found=$(git ls-files -z | xargs -0 stat -c '%s %n' 2>/dev/null | awk '$1 > 1048576 {printf "%.1f MB  %s\n", $1/1048576, $2}')
if [ -n "$found" ]; then flag "Berkas di atas 1 MB:"; echo "$found" | show; else ok "tidak ada berkas di atas 1 MB"; fi
found=$(git ls-files | grep -E '\.(sqlite|sqlite3|sql|dump|bak|zip|tar|gz|pdf)$')
if [ -n "$found" ]; then flag "Berkas basis data/arsip/PDF dilacak:"; echo "$found" | show; else ok "tidak ada"; fi

section "7. Cakupan .gitignore"
miss=""
for p in .env vendor/x node_modules/x public/build/x storage/logs/laravel.log storage/framework/sessions/x database/database.sqlite; do
  git check-ignore -q "$p" || miss="$miss $p"
done
if [ -n "$miss" ]; then flag "Belum diabaikan git:$miss"; else ok "semua jalur penting diabaikan"; fi

section "8. Isi .env.example"
if [ -f .env.example ]; then
  if grep -qE '^APP_KEY=.+' .env.example; then flag "APP_KEY di .env.example terisi"; else ok "APP_KEY kosong"; fi
  if grep -qE '^(DB_PASSWORD)=.+' .env.example; then flag "DB_PASSWORD di .env.example terisi"; else ok "DB_PASSWORD kosong"; fi
  grep -qE '^APP_DEBUG=true' .env.example && info "APP_DEBUG=true di contoh. Wajar untuk pengembangan; tulis di README bahwa produksi harus false."
else
  flag ".env.example tidak ada"
fi

section "9. Identitas penulis commit (apakah ini yang ingin dipublikasikan?)"
git log --all --format='%an <%ae>' | sort | uniq -c | show

section "10. Nama berkas yang mencurigakan (kata sandi, rahasia, kunci), sekarang dan di riwayat"
pat='(^|/)(pass|passwd|password|passwords|secret|secrets|credential|credentials|cred|token|tokens)[^/]*\.(txt|md|csv|json|ini|ya?ml|env|sql|bak|kdbx)$|\.(pem|key|p12|pfx|kdbx)$'
found=$(git ls-files | grep -iE "$pat")
if [ -n "$found" ]; then flag "Berkas ini dilacak git:"; echo "$found" | show; else ok "tidak ada di berkas saat ini"; fi
found=$(git log --all --name-only --format= 2>/dev/null | sort -u | grep -iE "$pat")
if [ -n "$found" ]; then flag "Berkas ini pernah ada di RIWAYAT:"; echo "$found" | show; else ok "tidak ada di riwayat"; fi

printf '\n== Ringkasan: %s temuan perlu ditinjau\n' "$problems"
[ "$problems" -eq 0 ]
