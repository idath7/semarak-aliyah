#!/usr/bin/env bash
# ==============================================================================
# SEMARAK ALIYAH - SMART DOCKER UPDATE & ZERO-DOWNTIME DEPLOYMENT AUTOMATION
# ==============================================================================
set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" >/dev/null 2>&1 && pwd)"
cd "$SCRIPT_DIR"

DEPLOY_STATE_FILE="$SCRIPT_DIR/backend/storage/logs/.last_deployed_commit"
BACKUP_DIR="$SCRIPT_DIR/database/backups"
MAX_BACKUP_FILES=14

MODE="interactive"
DRY_RUN=false
FORCE_UPDATE=false
FROM_COMMIT=""

# Parse argumen CLI (mendukung kombinasi misal: --smart --dry-run)
while [ $# -gt 0 ]; do
    case "$1" in
        --smart|-s)      MODE="smart" ;;
        --quick|-q)      MODE="quick" ;;
        --rebuild|-r)    MODE="rebuild" ;;
        --pull|-p)       MODE="pull" ;;
        --frontend|-f)   MODE="frontend" ;;
        --backup|-b)     MODE="backup" ;;
        --status)        MODE="status" ;;
        --audit)         MODE="audit" ;;
        --dry-run)       DRY_RUN=true ;;
        --force)         FORCE_UPDATE=true ;;
        --from-commit)
            shift
            FROM_COMMIT="${1:-}"
            ;;
        --help|-h)       MODE="help" ;;
        *)
            echo "⚠️  Opsi tidak dikenal: $1 (abaikan atau gunakan --help)"
            ;;
    esac
    shift || true
done

# Helper membaca key dari .env secara aman tanpa eksekusi shell
get_env_val() {
    local key="$1"
    local default_val="${2:-}"
    local env_file
    for env_file in "$SCRIPT_DIR/.env" "$SCRIPT_DIR/backend/.env"; do
        if [ -f "$env_file" ]; then
            local line
            line=$(grep -E "^[[:space:]]*${key}=" "$env_file" 2>/dev/null | tail -n 1 || true)
            if [ -n "$line" ]; then
                local val="${line#*=}"
                val="${val%$'\r'}"
                val="${val#"${val%%[![:space:]]*}"}"
                val="${val%"${val##*[![:space:]]}"}"
                if [[ "$val" =~ ^\"(.*)\"$ ]]; then
                    val="${BASH_REMATCH[1]}"
                elif [[ "$val" =~ ^\'(.*)\'$ ]]; then
                    val="${BASH_REMATCH[1]}"
                fi
                if [ -n "$val" ]; then
                    printf '%s' "$val"
                    return 0
                fi
            fi
        fi
    done
    printf '%s' "$default_val"
}

DB_NAME=$(get_env_val "DB_DATABASE" "semarak_db")
DB_USER=$(get_env_val "DB_USERNAME" "semarak_user")
PUBLIC_PORT=$(get_env_val "PUBLIC_PORT" "8002")
ADMIN_PORT=$(get_env_val "ADMIN_PORT" "8001")

print_banner() {
    echo "======================================================================"
    echo "  SEMARAK ALIYAH XIV - SMART DOCKER UPDATE & DEPLOYMENT CONTROLLER    "
    echo "======================================================================"
}

preflight_check() {
    if ! command -v git >/dev/null 2>&1; then
        echo "✗ Error: perintah 'git' tidak ditemukan di PATH."
        exit 1
    fi
    if ! docker compose version >/dev/null 2>&1; then
        if [ "$DRY_RUN" = "true" ]; then
            echo "! [DRY-RUN] 'docker compose' belum tersedia/aktif di environment ini; simulasi analisis Git tetap dilanjutkan."
        else
            echo "✗ Error: 'docker compose' tidak tersedia atau Docker daemon belum aktif."
            exit 1
        fi
    fi
}

is_service_running() {
    local svc="$1"
    docker compose ps --status running --services 2>/dev/null | grep -qx "$svc"
}

has_changed() {
    local pattern="$1"
    [ -n "${CHANGED_FILES:-}" ] && printf '%s\n' "$CHANGED_FILES" | grep -qE "$pattern"
}

rotate_backups() {
    local count
    count=$(ls -1t "$BACKUP_DIR"/backup_* 2>/dev/null | wc -l | tr -d ' ')
    if [ "${count:-0}" -gt "$MAX_BACKUP_FILES" ]; then
        ls -1t "$BACKUP_DIR"/backup_* 2>/dev/null | tail -n +"$((MAX_BACKUP_FILES + 1))" | while IFS= read -r old_file; do
            rm -f "$old_file"
        done
        echo "• Rotasi backup: mempertahankan $MAX_BACKUP_FILES cadangan terbaru."
    fi
}

backup_database() {
    local tag="${1:-manual}"
    echo "======================================================================"
    echo " [BACKUP] Membuat Cadangan Database PostgreSQL ($DB_NAME)..."
    echo "======================================================================"
    local timestamp tmp_file out_file
    timestamp=$(date +"%Y%m%d_%H%M%S")
    mkdir -p "$BACKUP_DIR"
    tmp_file="$BACKUP_DIR/backup_${tag}_${timestamp}.sql.tmp"

    if ! is_service_running "database"; then
        echo "! Kontainer 'database' belum aktif. Melewati proses pg_dump."
        return 0
    fi

    if docker compose exec -T database pg_dump -U "$DB_USER" "$DB_NAME" > "$tmp_file" 2>/dev/null && [ -s "$tmp_file" ]; then
        if command -v gzip >/dev/null 2>&1; then
            out_file="$BACKUP_DIR/backup_${tag}_${timestamp}.sql.gz"
            gzip -c "$tmp_file" > "$out_file"
            rm -f "$tmp_file"
        else
            out_file="$BACKUP_DIR/backup_${tag}_${timestamp}.sql"
            mv "$tmp_file" "$out_file"
        fi
        local size_human
        size_human=$(du -h "$out_file" 2>/dev/null | cut -f1 || echo "OK")
        echo "✓ Cadangan aman tersimpan: $out_file ($size_human)"
        rotate_backups
    else
        rm -f "$tmp_file"
        echo "⚠️  Peringatan: pg_dump gagal atau database kosong. File sementara dibersihkan."
    fi
}

pull_latest_code() {
    echo "======================================================================"
    echo " [GIT] Menarik Pembaruan Kode Terbaru dari GitHub..."
    echo "======================================================================"
    local current_branch
    current_branch=$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo "main")
    echo "• Branch aktif : $current_branch"
    # Bersihkan drift lockfile lokal sebelum pull agar fast-forward mulus
    git checkout -- backend/package-lock.json 2>/dev/null || true
    if git pull --ff-only origin "$current_branch"; then
        echo "✓ Berhasil memperbarui repositori dari origin/$current_branch."
    else
        echo "⚠️  Peringatan: Git pull --ff-only gagal. Periksa perubahan lokal sebelum melanjutkan."
        return 1
    fi
}

build_frontend_smart() {
    local need_install="${1:-true}"
    echo "======================================================================"
    if [ "$need_install" = "true" ]; then
        echo " [FRONTEND] Menginstal Dependensi (npm ci) & Build Vite Produksi..."
    else
        echo " [FRONTEND] Mengompilasi Aset Vite Produksi (Skip npm install)..."
    fi
    echo "======================================================================"

    # Hentikan daemon node watcher jika kebetulan masih aktif agar tidak terjadi race condition pada public/build
    if is_service_running "node"; then
        echo "• Menghentikan kontainer 'node' (vite --watch) agar build produksi bersih tanpa bentrok..."
        docker compose --profile dev stop node >/dev/null 2>&1 || true
    fi

    # Pastikan file hot Vite dev dihapus di mode produksi
    rm -f "$SCRIPT_DIR/backend/public/hot" 2>/dev/null || true

    if [ "$need_install" = "true" ]; then
        docker compose --profile dev run --rm --no-deps node sh -c "npm ci && npm run build"
    else
        docker compose --profile dev run --rm --no-deps node sh -c "npm run build"
    fi
    echo "✓ Aset frontend produksi berhasil dikompilasi ke backend/public/build."
}

reload_octane_after_frontend() {
    if is_service_running "frankenphp"; then
        echo "======================================================================"
        echo " [OCTANE] Menyegarkan Manifest Vite & Zero-Downtime Octane Reload..."
        echo "======================================================================"
        docker compose exec -T frankenphp php artisan view:clear >/dev/null 2>&1 || true
        docker compose exec -T frankenphp php artisan octane:reload
        echo "✓ Worker FrankenPHP Octane berhasil dimuat ulang (manifest Vite terbaru aktif)."
    fi
}

build_frontend() {
    build_frontend_smart "true"
}

update_dependencies() {
    echo "======================================================================"
    echo " [COMPOSER] Memperbarui Dependensi PHP Produksi..."
    echo "======================================================================"
    if is_service_running "frankenphp"; then
        docker compose exec -T frankenphp composer install --no-dev --optimize-autoloader --no-interaction
    else
        docker compose run --rm --no-deps frankenphp composer install --no-dev --optimize-autoloader --no-interaction
    fi
    echo "✓ Dependensi Composer tersinkronisasi."
}

apply_app_update() {
    local reload_mode="${1:-octane}" # octane | restart | skip
    echo "======================================================================"
    echo " [LARAVEL] Migrasi DB, Optimasi Cache & Zero-Downtime Octane Reload..."
    echo "======================================================================"
    if ! is_service_running "frankenphp"; then
        echo "• Kontainer frankenphp belum berjalan -> Menyalakan service stack..."
        docker compose up -d
    fi
    docker compose exec -T frankenphp php artisan app:update
    if [ "$reload_mode" = "restart" ]; then
        echo "• Konfigurasi runtime berubah -> Me-restart service frankenphp..."
        docker compose restart frankenphp
    fi
}

save_deployed_commit() {
    local commit_hash="${1:-}"
    if [ -n "$commit_hash" ]; then
        mkdir -p "$(dirname "$DEPLOY_STATE_FILE")"
        printf '%s\n' "$commit_hash" > "$DEPLOY_STATE_FILE" 2>/dev/null || true
    fi
}

check_health() {
    echo "======================================================================"
    echo " [HEALTHCHECK] Memverifikasi Status Kontainer & Endpoint Layanan..."
    echo "======================================================================"
    docker compose ps

    if command -v curl >/dev/null 2>&1; then
        local attempts=0 max_attempts=10 ok_pub=false ok_adm=false
        while [ $attempts -lt $max_attempts ]; do
            if curl -fsS -o /dev/null --max-time 3 "http://127.0.0.1:${PUBLIC_PORT}" 2>/dev/null; then
                ok_pub=true
            fi
            if curl -fsS -o /dev/null --max-time 3 "http://127.0.0.1:${ADMIN_PORT}" 2>/dev/null; then
                ok_adm=true
            fi
            if [ "$ok_pub" = "true" ] && [ "$ok_adm" = "true" ]; then
                break
            fi
            attempts=$((attempts + 1))
            sleep 1
        done
        echo "• Probe Web Publik (Port $PUBLIC_PORT) : $([ "$ok_pub" = "true" ] && echo "OK (200/3xx)" || echo "Belum merespons lokal / terproxy")"
        echo "• Probe Admin Panel (Port $ADMIN_PORT): $([ "$ok_adm" = "true" ] && echo "OK (200/3xx)" || echo "Belum merespons lokal / terproxy")"
    fi
}

run_security_audit() {
    echo "======================================================================"
    echo " [AUDIT] Memeriksa Keamanan Paket NPM (backend)..."
    echo "======================================================================"
    docker compose --profile dev run --rm --no-deps node npm audit
}

show_step_tag() {
    local flag="$1"
    local desc="$2"
    if [ "$flag" = "true" ]; then
        echo "  [JALANKAN] $desc"
    else
        echo "  [LEWATI]   $desc"
    fi
}

smart_update() {
    preflight_check
    local start_ts current_branch old_commit new_commit remote_commit
    start_ts=$(date +%s)
    current_branch=$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo "main")

    print_banner
    echo "• Mode        : SMART UPDATE $([ "$DRY_RUN" = "true" ] && echo "(DRY-RUN / SIMULASI)") $([ "$FORCE_UPDATE" = "true" ] && echo "(FORCE)")"
    echo "• Branch Git  : $current_branch"

    local need_infra_rebuild=false
    local need_pg_restart=false
    local need_php_restart=false
    local need_db_backup=false
    local need_migrate=false
    local need_composer=false
    local need_node_install=false
    local need_frontend_build=false
    local need_app_cache_reload=false
    local need_octane_reload=false
    local need_reverb_restart=false
    local need_scheduler_restart=false
    local need_queue_restart=false
    local need_npm_audit_warn=false
    CHANGED_FILES=""

    if [ -n "$FROM_COMMIT" ]; then
        # Dipanggil ulang oleh Self-Update Guard sesudah git pull selesai
        old_commit="$FROM_COMMIT"
        new_commit=$(git rev-parse HEAD)
        echo "• Lanjut pasca self-update skrip ($old_commit -> $new_commit)"
    else
        echo "• Memeriksa pembaruan terbaru dari origin/$current_branch..."
        if ! git fetch origin "$current_branch" --quiet 2>/dev/null; then
            echo "⚠️  Gagal terhubung ke origin/$current_branch. Membandingkan terhadap state deploy lokal terakhir..."
        fi

        local local_head saved_commit=""
        local_head=$(git rev-parse HEAD)
        remote_commit=$(git rev-parse "origin/$current_branch" 2>/dev/null || echo "$local_head")

        if [ -f "$DEPLOY_STATE_FILE" ]; then
            saved_commit=$(tr -d '[:space:]' < "$DEPLOY_STATE_FILE" 2>/dev/null || echo "")
        fi

        if [ "$local_head" = "$remote_commit" ] && [ -n "$saved_commit" ] && [ "$saved_commit" != "$local_head" ] && git cat-file -e "${saved_commit}^{commit}" 2>/dev/null; then
            # User sudah menjalankan git pull manual sebelumnya -> deteksi diff dari commit deploy terakhir
            old_commit="$saved_commit"
            new_commit="$local_head"
            echo "• Terdeteksi git pull manual sebelumnya ($old_commit -> $new_commit)."
        elif [ "$local_head" != "$remote_commit" ]; then
            old_commit="$local_head"
            new_commit="$remote_commit"
            echo "• Ditemukan commit baru di GitHub: ${old_commit:0:7} -> ${new_commit:0:7}"
        else
            old_commit="$local_head"
            new_commit="$local_head"
            if [ "$FORCE_UPDATE" = "false" ]; then
                echo "✓ Kode lokal sudah versi terbaru (${local_head:0:7})."
                # Tetap cek artefak kritis yang mungkin hilang
                if [ ! -f "$SCRIPT_DIR/backend/public/build/manifest.json" ] || [ ! -d "$SCRIPT_DIR/backend/vendor/laravel" ]; then
                    echo "! Terdeteksi artefak build/vendor belum lengkap; mengaktifkan pemulihan otomatis."
                else
                    if [ "$DRY_RUN" = "true" ]; then
                        echo "• [DRY-RUN] Tidak ada perubahan yang perlu dideploy pada commit ${local_head:0:7}."
                        return 0
                    fi
                    save_deployed_commit "$local_head"
                    check_health
                    echo "✓ Tidak ada perubahan baru yang perlu dideploy (0 detik update)."
                    return 0
                fi
            else
                echo "• Mode --force aktif: menjalankan sinkronisasi ulang pada commit ${local_head:0:7}."
            fi
        fi

        if [ "$DRY_RUN" = "false" ] && [ "$local_head" != "$remote_commit" ]; then
            git checkout -- backend/package-lock.json 2>/dev/null || true
            echo "• Menarik kode terbaru (git pull --ff-only)..."
            git pull --ff-only origin "$current_branch"
            new_commit=$(git rev-parse HEAD)

            # Self-Update Guard: jika docker-update.sh sendiri ikut diperbarui
            if git diff --name-only "$old_commit" "$new_commit" | grep -qx "docker-update.sh"; then
                echo "↻ Skrip docker-update.sh ikut diperbarui! Memuat ulang dengan versi terbaru..."
                local extra_flags=""
                [ "$FORCE_UPDATE" = "true" ] && extra_flags="--force"
                exec bash "$SCRIPT_DIR/docker-update.sh" --smart --from-commit "$old_commit" $extra_flags
            fi
        fi
    fi

    # Hitung daftar berkas berubah
    if [ -n "$old_commit" ] && [ -n "$new_commit" ] && [ "$old_commit" != "$new_commit" ]; then
        CHANGED_FILES=$(git diff --name-only "$old_commit" "$new_commit" 2>/dev/null || true)
    fi

    # Evaluasi Matriks Smart Update
    if has_changed '^(backend/Dockerfile|docker-compose\.yml|docker/entrypoint\.sh)$'; then
        need_infra_rebuild=true
        need_db_backup=true
    fi

    if has_changed '^docker/postgres/'; then
        need_pg_restart=true
        need_db_backup=true
    fi

    if has_changed '^(docker/frankenphp/|docker/php/)'; then
        need_php_restart=true
        need_app_cache_reload=true
    fi

    if has_changed '^backend/database/migrations/'; then
        need_migrate=true
        need_db_backup=true
    fi

    if has_changed '^backend/composer\.(json|lock)$' || [ ! -d "$SCRIPT_DIR/backend/vendor/laravel" ]; then
        need_composer=true
        need_app_cache_reload=true
    fi

    if has_changed '^backend/package(-lock)?\.json$' || [ ! -d "$SCRIPT_DIR/backend/node_modules" ]; then
        need_node_install=true
        need_frontend_build=true
        need_npm_audit_warn=true
    fi

    if [ "$need_node_install" = "true" ] || has_changed '^(backend/resources/(js|css|views)/|backend/vite\.config\.)' || [ ! -f "$SCRIPT_DIR/backend/public/build/manifest.json" ]; then
        need_frontend_build=true
        need_octane_reload=true
    fi

    if has_changed '^(backend/app/|backend/routes/|backend/config/|backend/bootstrap/|backend/resources/views/|backend/database/seeders/)'; then
        need_app_cache_reload=true
    fi

    if has_changed '^(backend/app/Events/|backend/routes/channels\.php|backend/config/(reverb|broadcasting)\.php)'; then
        need_reverb_restart=true
    fi

    if has_changed '^(backend/routes/console\.php|backend/app/Console/)'; then
        need_scheduler_restart=true
    fi

    if has_changed '^(backend/app/Jobs/|backend/app/Services/WhatsAppService\.php|backend/config/(queue|whatsapp)\.php)'; then
        need_queue_restart=true
    fi

    if [ "$FORCE_UPDATE" = "true" ]; then
        need_db_backup=true
        need_composer=true
        need_frontend_build=true
        need_migrate=true
        need_app_cache_reload=true
    fi

    echo "----------------------------------------------------------------------"
    echo " Berkas Berubah (${old_commit:0:7}..${new_commit:0:7}):"
    if [ -n "$CHANGED_FILES" ]; then
        local total_changed
        total_changed=$(printf '%s\n' "$CHANGED_FILES" | wc -l | tr -d ' ')
        printf '%s\n' "$CHANGED_FILES" | head -n 15 | sed 's/^/   • /'
        if [ "$total_changed" -gt 15 ]; then
            echo "   ... dan $((total_changed - 15)) berkas lainnya"
        fi
    else
        echo "   • (Tidak ada selisih commit; cek pemulihan/force)"
    fi
    echo "----------------------------------------------------------------------"
    echo " Rencana Eksekusi Smart Update:"
    show_step_tag "$need_db_backup"        "Backup Database PostgreSQL (.sql.gz + rotasi $MAX_BACKUP_FILES)"
    show_step_tag "$need_infra_rebuild"    "Rebuild & Recreate Docker Stack (Dockerfile / Compose)"
    show_step_tag "$need_pg_restart"       "Restart PostgreSQL & Tunggu Kesiapan DB"
    show_step_tag "$need_node_install"     "Instalasi Dependensi Node.js (npm ci)"
    show_step_tag "$need_frontend_build"   "Kompilasi Aset Frontend Produksi (Vite Build)"
    show_step_tag "$need_composer"         "Sinkronisasi Dependensi PHP (composer install --no-dev)"
    show_step_tag "$need_migrate"          "Migrasi Skema & Indeks Database PostgreSQL"
    show_step_tag "$need_app_cache_reload" "Optimasi Cache & Zero-Downtime Octane Reload"
    show_step_tag "$need_octane_reload"    "Reload Worker Octane (Sinkronisasi Manifest Vite Baru)"
    show_step_tag "$need_php_restart"      "Restart FrankenPHP (Caddy/PHP.ini berubah)"
    show_step_tag "$need_reverb_restart"   "Restart WebSocket Server (Reverb)"
    show_step_tag "$need_scheduler_restart" "Restart Cron Scheduler Worker"
    show_step_tag "$need_queue_restart"    "Restart Queue Worker (Antrean WA & Jobs)"
    echo "======================================================================"

    if [ "$DRY_RUN" = "true" ]; then
        echo "✓ [DRY-RUN SELESAI] Tidak ada perubahan yang diterapkan ke sistem."
        return 0
    fi

    # Eksekusi bertahap hanya pada komponen yang diperlukan
    if [ "$need_db_backup" = "true" ]; then
        backup_database "smart"
    fi

    if [ "$need_infra_rebuild" = "true" ]; then
        echo "======================================================================"
        echo " [INFRA] Membangun Ulang Stack Kontainer Docker..."
        echo "======================================================================"
        docker compose up -d --build
    elif [ "$need_pg_restart" = "true" ]; then
        echo "• Konfigurasi PostgreSQL berubah -> Me-restart service database..."
        docker compose restart database
        local pg_wait=0
        until docker compose exec -T database pg_isready -U "$DB_USER" -d "$DB_NAME" >/dev/null 2>&1 || [ $pg_wait -ge 20 ]; do
            sleep 1
            pg_wait=$((pg_wait + 1))
        done
    fi

    if [ "$need_frontend_build" = "true" ]; then
        build_frontend_smart "$need_node_install"
    fi

    if [ "$need_composer" = "true" ]; then
        update_dependencies
    fi

    if [ "$need_migrate" = "true" ] || [ "$need_app_cache_reload" = "true" ]; then
        if [ "$need_php_restart" = "true" ]; then
            apply_app_update "restart"
        else
            apply_app_update "octane"
        fi
    elif [ "$need_php_restart" = "true" ]; then
        echo "• Konfigurasi FrankenPHP berubah -> Me-restart frankenphp..."
        docker compose restart frankenphp
    elif [ "$need_octane_reload" = "true" ]; then
        reload_octane_after_frontend
    fi

    if [ "$need_reverb_restart" = "true" ] && is_service_running "reverb"; then
        echo "• File Event/Broadcasting berubah -> Me-restart reverb..."
        docker compose restart reverb
    fi

    if [ "$need_scheduler_restart" = "true" ] && is_service_running "scheduler"; then
        echo "• File Console/Schedule berubah -> Me-restart scheduler..."
        docker compose restart scheduler
    fi

    if [ "$need_queue_restart" = "true" ] && is_service_running "queue"; then
        echo "• File Job/WhatsAppService berubah -> Me-restart queue worker..."
        docker compose restart queue
    fi

    if [ "$need_npm_audit_warn" = "true" ]; then
        echo "• Info: package*.json berubah — jalankan './docker-update.sh --audit' bila ingin memverifikasi keamanan paket."
    fi

    save_deployed_commit "$new_commit"
    check_health

    local end_ts duration
    end_ts=$(date +%s)
    duration=$((end_ts - start_ts))
    echo "======================================================================"
    echo "✓ SMART UPDATE SELESAI DALAM ${duration} DETIK! Commit aktif: ${new_commit:0:7}"
    echo "======================================================================"
}

quick_update() {
    preflight_check
    local start_ts
    start_ts=$(date +%s)
    pull_latest_code
    backup_database "quick"
    build_frontend
    update_dependencies
    apply_app_update "octane"
    save_deployed_commit "$(git rev-parse HEAD)"
    check_health
    local end_ts
    end_ts=$(date +%s)
    echo "======================================================================"
    echo "✓ HOT-UPDATE PENUH SELESAI DALAM $((end_ts - start_ts)) DETIK (ZERO-DOWNTIME)!"
    echo "======================================================================"
}

full_rebuild() {
    preflight_check
    local start_ts
    start_ts=$(date +%s)
    pull_latest_code
    backup_database "rebuild"
    echo "======================================================================"
    echo " Membangun Ulang Docker Container (Full Rebuild)..."
    echo "======================================================================"
    docker compose up -d --build
    build_frontend
    apply_app_update "octane"
    save_deployed_commit "$(git rev-parse HEAD)"
    check_health
    local end_ts
    end_ts=$(date +%s)
    echo "======================================================================"
    echo "✓ FULL REBUILD SELESAI DALAM $((end_ts - start_ts)) DETIK!"
    echo "======================================================================"
}

show_help() {
    print_banner
    echo " Pemakaian: ./docker-update.sh [OPSI]"
    echo ""
    echo " Opsi Utama:"
    echo "   -s, --smart            Smart Update otomatis (hanya build/migrate/restart sesuai git diff)"
    echo "       --dry-run          Simulasi Smart Update tanpa mengeksekusi perubahan"
    echo "       --force            Paksa eksekusi langkah pembaruan walau commit sudah terbaru"
    echo "   -q, --quick            Hot-Update penuh (Git pull + Backup + npm ci + Vite + Composer + Octane)"
    echo "   -r, --rebuild          Full Rebuild Docker image + Frontend + Migrasi"
    echo "   -p, --pull             Tarik (Git pull) kode GitHub saja"
    echo "   -f, --frontend         Kompilasi aset Frontend Vite saja"
    echo "   -b, --backup           Buat cadangan database PostgreSQL (.sql.gz) saja"
    echo "       --status           Cek kesehatan kontainer & respons layanan HTTP"
    echo "       --audit            Jalankan npm audit keamanan di kontainer Node"
    echo "   -h, --help             Tampilkan bantuan ini"
    echo ""
}

case "$MODE" in
    smart)    smart_update ;;
    quick)    quick_update ;;
    rebuild)  full_rebuild ;;
    pull)     preflight_check && pull_latest_code ;;
    frontend) preflight_check && build_frontend && reload_octane_after_frontend ;;
    backup)   preflight_check && backup_database "manual" ;;
    status)   preflight_check && check_health ;;
    audit)    preflight_check && run_security_audit ;;
    help)     show_help ;;
    *)
        print_banner
        echo " Pilih mode pembaruan:"
        echo "   1) Smart Update Otomatis [Rekomendasi] (Deteksi Git Diff + Zero-Downtime)"
        echo "   2) Simulasi Smart Update (Dry-Run — Lihat Rencana Tanpa Mengubah Server)"
        echo "   3) Hot-Update Penuh (Git Pull + Backup + Build + Composer + Migrate + Reload)"
        echo "   4) Full Rebuild & Update Stack (Build Ulang Docker Image & Container)"
        echo "   5) Tarik (Git Pull) Kode GitHub Saja"
        echo "   6) Kompilasi Aset Frontend Saja"
        echo "   7) Backup Database PostgreSQL Saja (.sql.gz)"
        echo "   8) Cek Status Kesehatan Kontainer & Endpoint"
        echo "   9) Audit Keamanan Paket NPM"
        echo "   0) Keluar"
        echo "======================================================================"
        read -r -p " Pilihan Anda [0-9]: " choice
        case "$choice" in
            1) smart_update ;;
            2) DRY_RUN=true; smart_update ;;
            3) quick_update ;;
            4) full_rebuild ;;
            5) preflight_check && pull_latest_code ;;
            6) preflight_check && build_frontend && reload_octane_after_frontend ;;
            7) preflight_check && backup_database "manual" ;;
            8) preflight_check && check_health ;;
            9) preflight_check && run_security_audit ;;
            *) exit 0 ;;
        esac
        ;;
esac
