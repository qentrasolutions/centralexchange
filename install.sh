#!/usr/bin/env bash
# TX9 – Installation auf einem frischen Ubuntu 24.04 LTS (oder Debian 13)
#
# Installiert Apache, PHP, MariaDB und Asterisk, richtet Datenbank, Zugänge
# und Asterisk-Grundkonfiguration ein und gibt am Ende den Link zum
# Web-Installer aus. Alle Passwörter werden zufällig erzeugt.
#
# Aufruf aus einem ausgecheckten Repository:
#   sudo ./install.sh
#
# Optionen über Umgebungsvariablen:
#   TX9_DIR=/opt/tx9   Zielverzeichnis
#   TX9_SKIP_APT=1      Pakete nicht installieren (schon vorhanden)
#   TX9_LANG=de|en      Sprache der Ausgabe und des Web-Installers (auch: --lang=en).
#                      Ohne Angabe wird im Terminal gefragt, sonst gilt $LANG.
#   TX9_JITSI=meet.firma.at
#                      Jitsi Meet für Videokonferenzen unter diesem Namen mitinstallieren
#                      (auch: --jitsi=meet.firma.at; --no-jitsi = nicht fragen). Der Name
#                      braucht einen DNS-Eintrag auf diesen Server. Ohne Angabe wird im
#                      Terminal gefragt.
#   TX9_G729=1          G.729-Codec für Asterisk mitbauen (auch: --g729), siehe bin/tx9-install-g729.
#                      War er schon installiert, wird er bei jedem Update neu gebaut.
#   Die früheren Namen CENX_DIR, CENX_SKIP_APT, CENX_LANG und CENX_JITSI gelten weiter.
#
# Update einer Installation aus der Zeit vor der Umbenennung (CENX): install.sh
# erkennt /opt/cenx, verschiebt Anwendung, Daten und Konfiguration auf die
# neuen Namen (tx9) und lässt unter den alten Pfaden Verweise stehen. Datenbank,
# Zugangsdaten und Jitsi-App-ID werden übernommen.

set -Eeuo pipefail

# Frühere Namen der Optionen (vor der Umbenennung) gelten weiter
TX9_DIR="${TX9_DIR:-${CENX_DIR:-}}"
TX9_SKIP_APT="${TX9_SKIP_APT:-${CENX_SKIP_APT:-0}}"
[ -n "${TX9_LANG:-}" ] || [ -z "${CENX_LANG:-}" ] || TX9_LANG="$CENX_LANG"
[ -n "${TX9_JITSI:-}" ] || [ -z "${CENX_JITSI:-}" ] || TX9_JITSI="$CENX_JITSI"
LEGACY_DIR="/opt/cenx"
if [ -z "$TX9_DIR" ]; then
    TX9_DIR="/opt/tx9"
fi
SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DB_NAME="tx9"
DB_USER="tx9"
WEB_USER="www-data"
ASTERISK_DIR="/etc/asterisk"
TLS_DIR="/etc/tx9/tls"
ACME_DIR="/var/lib/tx9/acme"
LOG="/var/log/tx9-install.log"

# ---------------------------------------------------------------------------
# Sprache (Texte in lang/install/<code>.sh)
for arg in "$@"; do
    case "$arg" in
        --lang=*) TX9_LANG="${arg#--lang=}" ;;
        --jitsi=*) TX9_JITSI="${arg#--jitsi=}" ;;
        --no-jitsi) TX9_JITSI="-" ;;
        --g729) TX9_G729=1 ;;
    esac
done
available_langs() {
    local f
    for f in "$SRC_DIR"/lang/install/*.sh; do
        [ -f "$f" ] && basename "$f" .sh
    done
}
if [ -z "${TX9_LANG:-}" ] && [ -t 0 ] && [ -t 1 ]; then
    mapfile -t langs < <(available_langs)
    if [ "${#langs[@]}" -gt 1 ]; then
        printf '\nSprache / Language:\n'
        for i in "${!langs[@]}"; do
            name="$(sed -n 's/^LANG_NAME="\(.*\)"$/\1/p' "$SRC_DIR/lang/install/${langs[$i]}.sh")"
            printf '  %d) %s\n' "$((i + 1))" "$name"
        done
        read -r -p '[1]: ' choice || choice=""
        if [[ "$choice" =~ ^[0-9]+$ ]] && [ "$choice" -ge 1 ] && [ "$choice" -le "${#langs[@]}" ]; then
            TX9_LANG="${langs[$((choice - 1))]}"
        else
            TX9_LANG="${langs[0]}"
        fi
    fi
fi
if [ -z "${TX9_LANG:-}" ]; then
    locale_name="${LC_ALL:-${LANG:-}}"
    TX9_LANG="${locale_name%%[_.]*}"
fi
[[ "$TX9_LANG" =~ ^[a-z]{2}$ ]] && [ -f "$SRC_DIR/lang/install/$TX9_LANG.sh" ] || TX9_LANG=de
# shellcheck source=lang/install/de.sh
. "$SRC_DIR/lang/install/$TX9_LANG.sh"
export TX9_LANG

# Text in der gewählten Sprache; weitere Argumente füllen die %s-Platzhalter
msg() {
    local key="$1"; shift
    # shellcheck disable=SC2059
    printf "${MSG[$key]:-$key}" "$@"
}

say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m!!  %s\033[0m\n' "$*" >&2; }
die()  { printf '\033[1;31m%s\033[0m\n' "$*" >&2; exit 1; }
trap 'die "$(msg abort "$LINENO" "$LOG")"' ERR

shopt -u patsub_replacement 2>/dev/null || true   # "&" in Ersetzungen wörtlich nehmen

random() { openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "${1:-32}"; }

# Dienste starten: systemd auf echten Servern, init-Skripte in Containern
svc() {
    local action="$1" name="$2"
    if [ -d /run/systemd/system ]; then
        systemctl "$action" "$name" >>"$LOG" 2>&1
    else
        service "$name" "$action" >>"$LOG" 2>&1
    fi
}

# Platzhalter @@NAME@@ in einer Vorlage ersetzen (Werte ohne sed-Sonderzeichen-Probleme)
render() {
    local template="$1" target="$2"; shift 2
    local content
    content="$(cat "$template")"
    while [ "$#" -gt 1 ]; do
        content="${content//@@$1@@/$2}"
        shift 2
    done
    printf '%s\n' "$content" > "$target"
}

[ "$(id -u)" -eq 0 ] || die "$(msg need_root)"
[ -f "$SRC_DIR/composer.json" ] || die "$(msg wrong_dir)"
. /etc/os-release
case "${ID}:${VERSION_ID}" in
    ubuntu:24.04|debian:13) ;;
    *) warn "$(msg untested_os "$PRETTY_NAME")" ;;
esac
: > "$LOG"

# ---------------------------------------------------------------------------
# Bestehende Installation aus der Zeit vor der Umbenennung (CENX) übernehmen.
# Verzeichnisse werden verschoben, unter dem alten Namen bleibt ein Verweis,
# damit gespeicherte Pfade (Aufzeichnungen, Zertifikate, laufende Prozesse)
# weiter gelten.
move_legacy() {
    local old="$1" new="$2"
    [ -d "$old" ] && [ ! -L "$old" ] || return 0
    if [ -e "$new" ]; then
        warn "$(msg legacy_both "$old" "$new" "$old")"
        return 0
    fi
    mkdir -p "$(dirname "$new")"
    mv "$old" "$new"
    ln -s "$new" "$old"
}

migrate_legacy() {
    say "$(msg step_legacy)"
    move_legacy "$LEGACY_DIR" "$TX9_DIR"
    move_legacy /etc/cenx /etc/tx9
    move_legacy /var/lib/cenx /var/lib/tx9
    move_legacy "$ASTERISK_DIR/cenx" "$ASTERISK_DIR/tx9"
    move_legacy /var/spool/asterisk/monitor/cenx /var/spool/asterisk/monitor/tx9
    move_legacy /var/spool/asterisk/cenx-prompts /var/spool/asterisk/tx9-prompts
    move_legacy /var/spool/asterisk/cenx-fax /var/spool/asterisk/tx9-fax
    move_legacy /var/spool/cenx-mail /var/spool/tx9-mail
    if [ -f "$ACME_DIR/.well-known/acme-challenge/cenx-id" ] && [ ! -e "$ACME_DIR/.well-known/acme-challenge/tx9-id" ]; then
        mv "$ACME_DIR/.well-known/acme-challenge/cenx-id" "$ACME_DIR/.well-known/acme-challenge/tx9-id"
    fi
    # Protokolle unter neuem Namen weiterführen
    local log
    for log in backup telephony mesh; do
        [ ! -f "/var/log/cenx-$log.log" ] || [ -e "/var/log/tx9-$log.log" ] \
            || mv "/var/log/cenx-$log.log" "/var/log/tx9-$log.log"
    done
    # Systemdateien mit altem Namen: werden weiter unten unter neuem Namen angelegt
    rm -f /etc/cron.d/cenx-backup /etc/cron.d/cenx-telephony /etc/logrotate.d/cenx-backup /etc/sudoers.d/cenx
    rm -f /etc/php/*/apache2/conf.d/90-cenx.ini
    if [ -f /etc/apache2/sites-available/cenx.conf ]; then
        a2dissite -q cenx >>"$LOG" 2>&1 || true
        rm -f /etc/apache2/sites-available/cenx.conf
    fi
    # fail2ban: Sperren laufen unter neuem Dateinamen weiter (Einstellungen > Netzwerk schreibt sie neu)
    if [ -f /etc/fail2ban/jail.d/cenx.conf ] && [ ! -e /etc/fail2ban/jail.d/tx9.conf ]; then
        mv /etc/fail2ban/jail.d/cenx.conf /etc/fail2ban/jail.d/tx9.conf
    fi
    # Let's Encrypt: die Zertifikatsreihe "cenx" bleibt (certbot kann sie nicht umbenennen),
    # die Erneuerung ruft aber den neuen Helfer auf und nutzt das neue Verzeichnis.
    if [ -f /etc/letsencrypt/renewal/cenx.conf ]; then
        sed -i 's#/usr/local/sbin/cenx-system#/usr/local/sbin/tx9-system#g; s#/var/lib/cenx/#/var/lib/tx9/#g' \
            /etc/letsencrypt/renewal/cenx.conf
    fi
    if [ -f /usr/local/sbin/cenx-system ] && [ ! -L /usr/local/sbin/cenx-system ]; then
        rm -f /usr/local/sbin/cenx-system
        ln -s /usr/local/sbin/tx9-system /usr/local/sbin/cenx-system   # für ältere certbot-Hooks
    fi
}

# Werte der Asterisk-Datenbank (AstDB) mit altem Namen übernehmen: Nicht stören,
# Rufumleitung, Follow Me, Zeitplan-Schalter (cenx/…), Status und Abwesenheit
# (cenx-status, cenx-away) sowie angemeldete Warteschlangen-Agenten.
# Die Wege des Knotenverbunds (cenxroute) schreibt bin/tx9 mesh:run neu.
migrate_legacy_astdb() {
    asterisk -rx 'core show version' >/dev/null 2>&1 || return 0
    local line key value newkey family name
    while IFS= read -r line; do
        key="${line%%[[:space:]]:*}"
        key="${key%"${key##*[![:space:]]}"}"
        value="${line#*[[:space:]]: }"
        value="${value%"${value##*[![:space:]]}"}"
        case "$key" in
            /cenx/*|/cenx-status/*|/cenx-away/*) newkey="/tx9${key#/cenx}" ;;
            /Queue/PersistentMembers/cenx-*) newkey="/Queue/PersistentMembers/tx9-${key#/Queue/PersistentMembers/cenx-}" ;;
            *) continue ;;
        esac
        value="${value//@cenx-/@tx9-}"
        family="${newkey%/*}"; family="${family#/}"
        name="${newkey##*/}"
        asterisk -rx "database put \"$family\" \"$name\" \"${value//\"/}\"" >>"$LOG" 2>&1 || true
        family="${key%/*}"; family="${family#/}"
        asterisk -rx "database del \"$family\" \"${key##*/}\"" >>"$LOG" 2>&1 || true
    done < <(asterisk -rx 'database show' 2>/dev/null | grep -E '^/(cenx(/|-status/|-away/)|Queue/PersistentMembers/cenx-)' || true)
    asterisk -rx 'database deltree cenxroute' >>"$LOG" 2>&1 || true
}

# Nach dem Update übrig gebliebene Dateien mit altem Namen im Anwendungsverzeichnis
cleanup_legacy_files() {
    rm -f "$TX9_DIR"/bin/cenx "$TX9_DIR"/bin/cenx-firewall-probe "$TX9_DIR"/bin/cenx-sendmail "$TX9_DIR"/bin/cenx-system
    rm -f "$TX9_DIR"/deploy/apache/cenx.conf.template "$TX9_DIR"/deploy/cron/cenx-*.template \
        "$TX9_DIR"/deploy/php/cenx.ini "$TX9_DIR"/deploy/system/cenx-system.template
    rm -rf "$TX9_DIR"/deploy/asterisk/cenx
}

if { [ -f "$LEGACY_DIR/config/config.php" ] && [ ! -L "$LEGACY_DIR" ]; } || { [ -d /etc/cenx ] && [ ! -L /etc/cenx ]; }; then
    migrate_legacy
    # Lag das ausgecheckte Repository selbst in /opt/cenx, ist es jetzt das Zielverzeichnis
    if [ "$(readlink -f "$SRC_DIR")" = "$(readlink -f "$TX9_DIR")" ]; then
        SRC_DIR="$TX9_DIR"
    fi
fi

# ---------------------------------------------------------------------------
# Videokonferenzen (Jitsi Meet): Name festlegen, eingerichtet wird nach Apache
JITSI_DOMAIN=""
JITSI_APP_ID="tx9"
JITSI_SECRET=""
JITSI_JVB_PORT="20500"
if [ -f "$TX9_DIR/config/config.php" ]; then
    JITSI_DOMAIN="$(php -r '$c = require $argv[1]; echo $c["jitsi"]["domain"] ?? "";' "$TX9_DIR/config/config.php" 2>/dev/null || true)"
    JITSI_SECRET="$(php -r '$c = require $argv[1]; echo $c["jitsi"]["app_secret"] ?? "";' "$TX9_DIR/config/config.php" 2>/dev/null || true)"
    # Bestehende App-ID behalten (vor der Umbenennung "cenx"), sonst passen die Tokens nicht zu Prosody
    existing_app_id="$(php -r '$c = require $argv[1]; echo $c["jitsi"]["app_id"] ?? "";' "$TX9_DIR/config/config.php" 2>/dev/null || true)"
    [ -z "$existing_app_id" ] || JITSI_APP_ID="$existing_app_id"
fi
if [ -n "${TX9_JITSI:-}" ] && [ "$TX9_JITSI" != "-" ]; then
    JITSI_DOMAIN="$TX9_JITSI"
elif [ "${TX9_JITSI:-}" = "-" ]; then
    JITSI_DOMAIN=""
elif [ -z "$JITSI_DOMAIN" ] && [ -t 0 ] && [ -t 1 ]; then
    printf '\n%s\n' "$(msg ask_jitsi)"
    read -r -p "$(msg ask_jitsi_prompt) " JITSI_DOMAIN || JITSI_DOMAIN=""
fi
JITSI_DOMAIN="$(printf '%s' "$JITSI_DOMAIN" | tr 'A-Z' 'a-z' | sed 's#^https\?://##; s#/.*$##')"
if [ -n "$JITSI_DOMAIN" ] && ! [[ "$JITSI_DOMAIN" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$ ]]; then
    die "$(msg jitsi_bad_domain "$JITSI_DOMAIN")"
fi
[ -z "$JITSI_DOMAIN" ] || [ -n "$JITSI_SECRET" ] || JITSI_SECRET="$(random 48)"

# ---------------------------------------------------------------------------
say "$(msg step_packages)"
if [ "${TX9_SKIP_APT:-0}" != "1" ]; then
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -q >>"$LOG" 2>&1
    # Erst in eine Variable: grep -q würde apt-cache per SIGPIPE beenden (pipefail)
    candidate="$(apt-cache policy asterisk 2>/dev/null | awk '/Candidate:/ {print $2}')"
    [ -n "$candidate" ] && [ "$candidate" != "(none)" ] \
        || die "$(msg no_asterisk)"
    apt-get install -y -q --no-install-recommends \
        apache2 libapache2-mod-php php-cli php-mysql php-mbstring php-xml php-curl php-gd \
        mariadb-server \
        asterisk asterisk-modules asterisk-core-sounds-en-gsm \
        unixodbc odbc-mariadb \
        composer git unzip openssl ssl-cert ca-certificates curl \
        sudo certbot ufw fail2ban cron smbclient openssh-client gnupg \
        sox libsox-fmt-mp3 ghostscript libtiff-tools >>"$LOG" 2>&1
    # Deutsche Ansagen, falls im Paketarchiv vorhanden
    apt-get install -y -q asterisk-prompt-de >>"$LOG" 2>&1 || warn "$(msg no_german_prompts)"
fi
# Das Paket asterisk-prompt-de (GPL-2) nennt zwei Dateien anders, als Asterisk 20 sie für
# deutsche Zahlen sucht: "ein" in 100/1000 (digits/1N) und die Sterntaste (digits/star).
DE_DIGITS=/usr/share/asterisk/sounds/de/digits
if [ -d "$DE_DIGITS" ]; then
    [ -e "$DE_DIGITS/1N.gsm" ] || [ ! -f "$DE_DIGITS/ein.gsm" ] || ln -s ein.gsm "$DE_DIGITS/1N.gsm"
    [ -e "$DE_DIGITS/star.gsm" ] || [ ! -f "$DE_DIGITS/Star.gsm" ] || ln -s Star.gsm "$DE_DIGITS/star.gsm"
fi

# ---------------------------------------------------------------------------
say "$(msg step_copy "$TX9_DIR")"
mkdir -p "$TX9_DIR"
if [ "$SRC_DIR" != "$TX9_DIR" ]; then
    # config/ und var/ einer bestehenden Installation bleiben erhalten
    tar -C "$SRC_DIR" --exclude=./vendor --exclude=./config/config.php --exclude=./var --exclude=./.git -cf - . \
        | tar -C "$TX9_DIR" -xf -
fi
cd "$TX9_DIR"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --optimize-autoloader >>"$LOG" 2>&1
mkdir -p var
chown -R root:root "$TX9_DIR"
chown -R "$WEB_USER":"$WEB_USER" var
chmod 0750 var

# ---------------------------------------------------------------------------
say "$(msg step_mariadb)"
svc enable mariadb || true
svc start mariadb
CONFIG="$TX9_DIR/config/config.php"
if [ -f "$CONFIG" ]; then
    warn "$(msg config_exists)"
    DB_PASS="$(php -r '$c = require $argv[1]; echo $c["database"]["password"];' "$CONFIG")"
    AMI_SECRET="$(php -r '$c = require $argv[1]; echo $c["asterisk"]["ami"]["secret"] ?? "";' "$CONFIG")"
    APP_KEY="$(php -r '$c = require $argv[1]; echo $c["app_key"] ?? "";' "$CONFIG")"
    # Datenbank und Benutzer der bestehenden Installation behalten (vor der Umbenennung "cenx")
    existing_db="$(php -r '$c = require $argv[1]; echo preg_match("/dbname=([^;]+)/", $c["database"]["dsn"] ?? "", $m) ? $m[1] : "";' "$CONFIG")"
    existing_db_user="$(php -r '$c = require $argv[1]; echo $c["database"]["user"] ?? "";' "$CONFIG")"
    [ -z "$existing_db" ] || DB_NAME="$existing_db"
    [ -z "$existing_db_user" ] || DB_USER="$existing_db_user"
else
    DB_PASS="$(random 32)"
    AMI_SECRET="$(random 32)"
    APP_KEY="$(php "$TX9_DIR/bin/tx9" key:generate)"
fi
[ -n "$AMI_SECRET" ] || AMI_SECRET="$(random 32)"
[ -n "$APP_KEY" ] || APP_KEY="$(php "$TX9_DIR/bin/tx9" key:generate)"

mysql --protocol=socket -uroot <<SQL >>"$LOG" 2>&1
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
CREATE USER IF NOT EXISTS '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

# ---------------------------------------------------------------------------
say "$(msg step_config)"
cat > "$CONFIG" <<PHP
<?php

// Erzeugt von install.sh am $(date -u +%Y-%m-%dT%H:%M:%SZ). Enthält Zugangsdaten: nicht weitergeben.
return [
    'app_name' => 'TX9',
    'debug' => false,
    'force_secure_cookie' => true,
    'app_key' => '$APP_KEY',
    'var_dir' => '$TX9_DIR/var',
    'asterisk' => [
        'ami' => [
            'host' => '127.0.0.1',
            'port' => 5038,
            'username' => 'tx9',
            'secret' => '$AMI_SECRET',
        ],
        'config_dir' => '$ASTERISK_DIR/tx9',
    ],
    'database' => [
        'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=$DB_NAME;charset=utf8mb4',
        'user' => '$DB_USER',
        'password' => '$DB_PASS',
    ],
$(if [ -n "$JITSI_DOMAIN" ]; then cat <<JITSI
    // Videokonferenzen: Startwerte, Einstellungen > Videokonferenzen hat Vorrang
    'jitsi' => [
        'enabled' => true,
        'domain' => '$JITSI_DOMAIN',
        'app_id' => '$JITSI_APP_ID',
        'app_secret' => '$JITSI_SECRET',
        'jvb_port' => $JITSI_JVB_PORT,
    ],
JITSI
fi)
];
PHP
chown root:"$WEB_USER" "$CONFIG"
chmod 0640 "$CONFIG"

# ---------------------------------------------------------------------------
say "$(msg step_asterisk)"
if [ ! -d "$ASTERISK_DIR.dist" ]; then
    cp -a "$ASTERISK_DIR" "$ASTERISK_DIR.dist"   # Original der Distribution aufheben
fi
for f in pjsip.conf extensions.conf voicemail.conf cdr.conf cdr_adaptive_odbc.conf modules.conf \
         rtp.conf http.conf logger.conf queues.conf musiconhold.conf res_parking.conf confbridge.conf; do
    install -m 0640 -o asterisk -g asterisk "deploy/asterisk/$f" "$ASTERISK_DIR/$f"
done
render deploy/asterisk/manager.conf.template "$ASTERISK_DIR/manager.conf" AMI_SECRET "$AMI_SECRET"
render deploy/asterisk/res_odbc.conf.template "$ASTERISK_DIR/res_odbc.conf" DB_USER "$DB_USER" DB_PASSWORD "$DB_PASS"
chown asterisk:asterisk "$ASTERISK_DIR/manager.conf" "$ASTERISK_DIR/res_odbc.conf"
chmod 0640 "$ASTERISK_DIR/manager.conf" "$ASTERISK_DIR/res_odbc.conf"
render deploy/asterisk/odbc.ini.template /etc/odbc.ini DB_HOST 127.0.0.1 DB_PORT 3306 DB_NAME "$DB_NAME"

# Hier schreibt das Webinterface; Asterisk liest über die Gruppe.
install -d -m 2770 -o "$WEB_USER" -g asterisk "$ASTERISK_DIR/tx9"
for f in pjsip.conf extensions.conf voicemail.conf queues.conf musiconhold.conf res_parking.conf confbridge.conf; do
    [ -f "$ASTERISK_DIR/tx9/$f" ] || install -m 0640 -o "$WEB_USER" -g asterisk /dev/null "$ASTERISK_DIR/tx9/$f"
done
# Startwerte für Transports und RTP, bis das Webinterface sie mit den eigenen Einstellungen ersetzt
for f in transports.conf rtp.conf; do
    [ -f "$ASTERISK_DIR/tx9/$f" ] || install -m 0640 -o "$WEB_USER" -g asterisk "deploy/asterisk/tx9/$f" "$ASTERISK_DIR/tx9/$f"
done
rm -f "$ASTERISK_DIR/tx9/transport-tls.conf"   # Vorgänger, jetzt Teil von transports.conf
# Ansagen und Wartemusik schreibt das Webinterface, Aufzeichnungen schreibt Asterisk;
# die jeweils andere Seite liest (und löscht abgelaufene Aufzeichnungen) über die Gruppe.
install -d -m 0755 /var/lib/tx9
install -d -m 2770 -o "$WEB_USER" -g asterisk /var/lib/tx9/sounds
install -d -m 0755 -o asterisk -g asterisk /var/spool/asterisk/monitor
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/monitor/tx9
# Per Telefon (*77) aufgenommene Ansagen: Asterisk schreibt, das Webinterface übernimmt und löscht
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/tx9-prompts
# Ausgehende E-Mails: Asterisk legt Sprachnachrichten über bin/tx9-sendmail ab,
# das Webinterface Benachrichtigungen; bin/tx9 mail:run verschickt per SMTP.
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/tx9-mail
# Fax: Asterisk legt empfangene Faxe in in/ ab, das Webinterface die zu sendenden in out/,
# Asterisk schreibt dort die Ergebnisse; die PDFs liegen im Faxarchiv (bin/tx9 fax:run).
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/tx9-fax
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/tx9-fax/in
install -d -m 2770 -o "$WEB_USER" -g asterisk /var/spool/asterisk/tx9-fax/out
install -d -m 0750 -o "$WEB_USER" -g "$WEB_USER" /var/lib/tx9/fax
# Rückruf aus Warteschlangen: Asterisk legt Anforderungen und Ergebnisse ab,
# bin/tx9 queue:callbacks übernimmt sie und löscht sie danach.
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/tx9-callback
# Webclient: Sprachnachrichten liest das Webinterface direkt aus dem Spool von
# Asterisk (Löschen und Verschieben laufen über AMI). Wirksam nach dem Neustart
# des Webservers am Ende der Installation.
usermod -aG asterisk "$WEB_USER"

# Zertifikat für Apache und Asterisk. Anfangs selbst signiert, Let's Encrypt im Webinterface.
[ -f /etc/ssl/certs/ssl-cert-snakeoil.pem ] || make-ssl-cert generate-default-snakeoil --force-overwrite >>"$LOG" 2>&1
install -d -m 0755 "$TLS_DIR" "$ACME_DIR"
if [ ! -f "$TLS_DIR/fullchain.pem" ]; then
    install -m 0644 -o root -g root /etc/ssl/certs/ssl-cert-snakeoil.pem "$TLS_DIR/fullchain.pem"
    install -m 0640 -o root -g asterisk /etc/ssl/private/ssl-cert-snakeoil.key "$TLS_DIR/privkey.pem"
fi
# Kennung dieses Servers für die Firewall-Prüfung: Die Gegenstelle ruft sie
# über Port 80 ab, so ist sicher, dass die Weiterleitung auf diesen Server zeigt.
install -d -m 0755 "$ACME_DIR/.well-known/acme-challenge"
if [ ! -s "$ACME_DIR/.well-known/acme-challenge/tx9-id" ]; then
    od -An -N16 -tx1 /dev/urandom | tr -d ' \n' >"$ACME_DIR/.well-known/acme-challenge/tx9-id"
    chmod 0644 "$ACME_DIR/.well-known/acme-challenge/tx9-id"
fi

svc enable asterisk || true
svc restart asterisk || svc start asterisk
for _ in $(seq 1 20); do
    asterisk -rx 'core show version' >/dev/null 2>&1 && break
    sleep 1
done
asterisk -rx 'core show version' >/dev/null 2>&1 || warn "$(msg asterisk_not_ready)"
migrate_legacy_astdb

# G.729 (codec_g729.so aus asterisk-g72x mit bcg729): auf Wunsch, und neu bauen, wenn es
# schon installiert war, denn nach einem Asterisk-Update passt das alte Modul nicht mehr
if [ "${TX9_G729:-0}" = "1" ] \
    || [ -n "$(find /usr/lib -name codec_g729.so -path '*asterisk/modules*' -print -quit 2>/dev/null)" ]; then
    say "$(msg step_g729)"
    # Über bash aufrufen: hängt nicht davon ab, dass das Skript ausführbar ausgecheckt ist
    TX9_SKIP_APT="${TX9_SKIP_APT:-0}" bash "$TX9_DIR/bin/tx9-install-g729" >>"$LOG" 2>&1 \
        || warn "$(msg g729_failed "$LOG, /var/log/tx9-g729-build.log")"
fi

# ---------------------------------------------------------------------------
say "$(msg step_apache)"
# Als erste Site laden (000-…): Apache nimmt für Anfragen ohne passenden ServerName
# (IP-Adresse, eigener Name der Anlage) die zuerst geladene Site. Eine Jitsi-Site
# (<domain>.conf) würde sonst vor "tx9.conf" einsortiert und alles übernehmen.
if [ -f /etc/apache2/sites-available/tx9.conf ]; then
    a2dissite -q tx9 >>"$LOG" 2>&1 || true
    rm -f /etc/apache2/sites-available/tx9.conf
fi
render deploy/apache/tx9.conf.template /etc/apache2/sites-available/000-tx9.conf APP_DIR "$TX9_DIR"
a2enmod -q ssl rewrite headers proxy proxy_http proxy_wstunnel >>"$LOG" 2>&1
a2dissite -q 000-default >>"$LOG" 2>&1 || true
a2ensite -q 000-tx9 >>"$LOG" 2>&1
apache2ctl configtest >>"$LOG" 2>&1 || die "$(msg apache_broken "$LOG")"
svc enable apache2 || true
svc restart apache2 || svc start apache2

# ---------------------------------------------------------------------------
if [ -n "$JITSI_DOMAIN" ]; then
    say "$(msg step_jitsi "$JITSI_DOMAIN")"
    if [ "${TX9_SKIP_APT:-0}" != "1" ]; then
        # Paketquelle des Jitsi-Projekts (signiert)
        install -d -m 0755 /usr/share/keyrings
        curl -fsSL https://download.jitsi.org/jitsi-key.gpg.key \
            | gpg --dearmor --yes -o /usr/share/keyrings/jitsi-keyring.gpg 2>>"$LOG"
        echo 'deb [signed-by=/usr/share/keyrings/jitsi-keyring.gpg] https://download.jitsi.org stable/' \
            > /etc/apt/sources.list.d/jitsi-stable.list
        apt-get update -q >>"$LOG" 2>&1
        # Antworten für die Paket-Einrichtung: eigener Name, vorerst selbst signiert
        # (Let's Encrypt holt danach Einstellungen > Zertifikat für beide Namen),
        # Anmeldung nur mit Token von TX9.
        debconf-set-selections <<DEBCONF
jitsi-videobridge2 jitsi-videobridge/jvb-hostname string $JITSI_DOMAIN
jitsi-meet-web-config jitsi-meet/cert-choice select Generate a new self-signed certificate
jitsi-meet-web-config jitsi-meet/jaas-choice boolean false
jitsi-meet-tokens jitsi-meet-tokens/appid string $JITSI_APP_ID
jitsi-meet-tokens jitsi-meet-tokens/appsecret password $JITSI_SECRET
DEBCONF
        # Ohne Empfehlungen: Jitsi richtet sich dann in Apache ein statt nginx mitzubringen.
        apt-get install -y -q --no-install-recommends jitsi-meet jitsi-meet-tokens >>"$LOG" 2>&1 \
            || die "$(msg jitsi_failed "$LOG")"
    fi
    grep -qE "[[:space:]]$JITSI_DOMAIN([[:space:]]|\$)" /etc/hosts || echo "127.0.0.1 $JITSI_DOMAIN" >> /etc/hosts
    a2enmod -q ssl proxy proxy_http >>"$LOG" 2>&1
fi

# ---------------------------------------------------------------------------
say "$(msg step_backup)"
# Sicherungen liegen in var/backups; Apache darf lesen (Herunterladen) und schreiben (Hochladen).
install -d -m 0770 -o root -g "$WEB_USER" "$TX9_DIR/var/backups"
render deploy/cron/tx9-backup.template /etc/cron.d/tx9-backup APP_DIR "$TX9_DIR"
chmod 0644 /etc/cron.d/tx9-backup
touch /var/log/tx9-backup.log && chmod 0640 /var/log/tx9-backup.log
# Tägliche Wartung der Telefonanlage (Feiertage, Aufbewahrung der Aufzeichnungen)
render deploy/cron/tx9-telephony.template /etc/cron.d/tx9-telephony APP_DIR "$TX9_DIR" WEB_USER "$WEB_USER"
chmod 0644 /etc/cron.d/tx9-telephony
install -m 0640 -o "$WEB_USER" -g adm /dev/null /var/log/tx9-telephony.log 2>/dev/null \
    || touch /var/log/tx9-telephony.log
install -m 0640 -o "$WEB_USER" -g adm /dev/null /var/log/tx9-mesh.log 2>/dev/null \
    || touch /var/log/tx9-mesh.log
cat > /etc/logrotate.d/tx9-backup <<'ROTATE'
/var/log/tx9-backup.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
}
ROTATE
for dir in /etc/php/*/apache2/conf.d; do
    [ -d "$dir" ] && install -m 0644 deploy/php/tx9.ini "$dir/90-tx9.ini"
done
svc enable cron || true
svc start cron || true
svc reload apache2 || true

# ---------------------------------------------------------------------------
say "$(msg step_helper)"
# Das Webinterface (www-data) darf über sudo genau drei feste Befehle als root starten.
render deploy/system/tx9-system.template /usr/local/sbin/tx9-system APP_DIR "$TX9_DIR"
chown root:root /usr/local/sbin/tx9-system
chmod 0755 /usr/local/sbin/tx9-system
chmod 0755 "$TX9_DIR/bin/tx9-system"
install -m 0440 -o root -g root deploy/system/sudoers /etc/sudoers.d/tx9.tmp
if visudo -cf /etc/sudoers.d/tx9.tmp >>"$LOG" 2>&1; then
    mv /etc/sudoers.d/tx9.tmp /etc/sudoers.d/tx9
else
    rm -f /etc/sudoers.d/tx9.tmp
    warn "$(msg sudoers_invalid)"
fi
# Erneuerung der Zertifikate: certbot bringt einen systemd-Timer mit
svc enable certbot.timer || true
if [ -n "$JITSI_DOMAIN" ]; then
    # Teilnehmerzahl, Token-Zugang, Medien-Port und Firmenlogo in Jitsi eintragen
    /usr/local/sbin/tx9-system jitsi-apply >>"$LOG" 2>&1 || warn "$(msg jitsi_apply_failed "$LOG")"
fi

# ---------------------------------------------------------------------------
say "$(msg step_unlock)"
TOKEN="$(runuser -u "$WEB_USER" -- php -r '
    require $argv[1] . "/vendor/autoload.php";
    if (is_file($argv[1] . "/var/installed.lock")) { exit(3); }
    echo (new Tx9\Installer\InstallState($argv[1] . "/var"))->createToken();
' "$TX9_DIR")" || {
    say "$(msg already_installed)"
    runuser -u "$WEB_USER" -- php "$TX9_DIR/bin/tx9" migrate
    # Transports, NAT und RTP aus den gespeicherten Einstellungen neu erzeugen
    runuser -u "$WEB_USER" -- php "$TX9_DIR/bin/tx9" asterisk:apply --force \
        || warn "$(msg apply_failed)"
    svc restart asterisk || true
    cleanup_legacy_files
    exit 0
}
cleanup_legacy_files

IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
cat <<DONE

$(printf '\033[1;32m')$(msg done_title)$(printf '\033[0m')

$(msg done_open)

    https://${IP:-<server-ip>}/install?token=$TOKEN&lang=$TX9_LANG

$(msg done_cert)

$(msg done_ports)
    80/tcp             $(msg port_acme)
    443/tcp            $(msg port_web)
    5060/udp, 5060/tcp $(msg port_sip)
    5061/tcp           $(msg port_sips)
    10000-20000/udp    $(msg port_rtp)
$( [ -z "$JITSI_DOMAIN" ] || printf '    %-18s %s\n' "$JITSI_JVB_PORT/udp" "$(msg port_jitsi)" )
$( [ -z "$JITSI_DOMAIN" ] || printf '\n%s\n' "$(msg done_jitsi "$JITSI_DOMAIN")" )

$(msg done_log "$LOG")
DONE
