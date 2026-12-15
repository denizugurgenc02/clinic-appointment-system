#!/usr/bin/env bash
# NFR4 ölçümü: aynı anda N kullanıcı giriş yapar (varsayılan 100); giriş isteği yönlendirmesiyle birlikte ölçülür.
# Kullanım: bin/load-login.sh [kullanıcı sayısı] [adres] [e-posta] [parola]
# Çıktı: başarı oranı ve süre dağılımı. Eşik (SRS): en fazla 3 sn, en az %90 başarı.
set -u
N="${1:-100}"; BASE="${2:-http://localhost:8000}"; EMAIL="${3:-hasta@klinik.test}"; PASS="${4:-Klinik123!}"
DIR="$(mktemp -d)"; command -v cygpath >/dev/null && DIR="$(cygpath -m "$DIR")" # Windows curl /tmp yolunu görmez
trap 'rm -rf "$DIR"' EXIT

one() {
    i="$1"; jar="$DIR/jar$i"
    token=$(curl -s -c "$jar" -b "$jar" "$BASE/login" | grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//')
    # Süre yalnızca giriş isteğini (POST + yönlendirilen sayfa) kapsar
    curl -s -o /dev/null -L -c "$jar" -b "$jar" --data-urlencode "_csrf=$token" --data-urlencode "email=$EMAIL" \
        --data-urlencode "password=$PASS" -w '%{time_total} %{http_code} %{url_effective}\n' "$BASE/login" > "$DIR/r$i"
}

start=$(date +%s%N)
for i in $(seq 1 "$N"); do one "$i" & done
wait
end=$(date +%s%N)

cat "$DIR"/r* | awk -v n="$N" -v total="$(( (end - start) / 1000000 ))" '
    { t[NR] = $1; if ($2 == 200 && $3 !~ /login/) ok++; if ($1 <= 3) fast++; sum += $1 }
    END {
        c = asort(t)
        printf "kullanıcı: %d, başarılı: %d (%%%.0f)\n", n, ok, 100 * ok / n
        printf "3 sn içinde tamamlanan: %d (%%%.0f)\n", fast, 100 * fast / n
        printf "süre: ortalama %.2f sn, ortanca %.2f sn, %%95 %.2f sn, en yavaş %.2f sn (hepsi %.1f sn sürdü)\n", sum / c, t[int((c + 1) / 2)], t[int(c * 0.95)], t[c], total / 1000
    }'
