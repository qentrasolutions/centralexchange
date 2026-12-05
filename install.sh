#!/usr/bin/env bash
# CENX – Installation auf einem frischen Ubuntu 24.04 LTS (oder Debian 13)
#
# Installiert Apache, PHP, MariaDB und Asterisk, richtet Datenbank, Zugänge
# und Asterisk-Grundkonfiguration ein und gibt am Ende den Link zum
# Web-Installer aus. Alle Passwörter werden zufällig erzeugt.
#
# Aufruf aus einem ausgecheckten Repository:
#   sudo ./install.sh
#
# Optionen über Umgebungsvariablen:
#   CENX_DIR=/opt/cenx   Zielverzeichnis
#   CENX_SKIP_APT=1      Pakete nicht installieren (schon vorhanden)
#   CENX_LANG=de|en      Sprache der Ausgabe und des Web-Installers (auch: --lang=en).
#                      Ohne Angabe wird im Terminal gefragt, sonst gilt $LANG.
#   CENX_JITSI=meet.firma.at
#                      Jitsi Meet für Videokonferenzen unter diesem Namen mitinstallieren
#                      (auch: --jitsi=meet.firma.at; --no-jitsi = nicht fragen). Der Name
#                      braucht einen DNS-Eintrag auf diesen Server. Ohne Angabe wird im
#                      Terminal gefragt.

set -Eeuo pipefail

CENX_DIR="${CENX_DIR:-/opt/cenx}"
SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DB_NAME="cenx"
DB_USER="cenx"
WEB_USER="www-data"
ASTERISK_DIR="/etc/asterisk"
TLS_DIR="/etc/cenx/tls"
ACME_DIR="/var/lib/cenx/acme"
LOG="/var/log/cenx-install.log"

# ---------------------------------------------------------------------------
# Sprache (Texte in lang/install/<code>.sh)
for arg in "$@"; do
    case "$arg" in
        --lang=*) CENX_LANG="${arg#--lang=}" ;;
        --jitsi=*) CENX_JITSI="${arg#--jitsi=}" ;;
        --no-jitsi) CENX_JITSI="-" ;;
    esac
done
available_langs() {
    local f
    for f in "$SRC_DIR"/lang/install/*.sh; do
        [ -f "$f" ] && basename "$f" .sh
    done
}
if [ -z "${CENX_LANG:-}" ] && [ -t 0 ] && [ -t 1 ]; then
    mapfile -t langs < <(available_langs)
    if [ "${#langs[@]}" -gt 1 ]; then
        printf '\nSprache / Language:\n'
        for i in "${!langs[@]}"; do
            name="$(sed -n 's/^LANG_NAME="\(.*\)"$/\1/p' "$SRC_DIR/lang/install/${langs[$i]}.sh")"
            printf '  %d) %s\n' "$((i + 1))" "$name"
        done
        read -r -p '[1]: ' choice || choice=""
        if [[ "$choice" =~ ^[0-9]+$ ]] && [ "$choice" -ge 1 ] && [ "$choice" -le "${#langs[@]}" ]; then
            CENX_LANG="${langs[$((choice - 1))]}"
        else
            CENX_LANG="${langs[0]}"
        fi
    fi
fi
if [ -z "${CENX_LANG:-}" ]; then
    locale_name="${LC_ALL:-${LANG:-}}"
    CENX_LANG="${locale_name%%[_.]*}"
fi
[[ "$CENX_LANG" =~ ^[a-z]{2}$ ]] && [ -f "$SRC_DIR/lang/install/$CENX_LANG.sh" ] || CENX_LANG=de
# shellcheck source=lang/install/de.sh
. "$SRC_DIR/lang/install/$CENX_LANG.sh"
export CENX_LANG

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
# Videokonferenzen (Jitsi Meet): Name festlegen, eingerichtet wird nach Apache
JITSI_DOMAIN=""
JITSI_APP_ID="cenx"
JITSI_SECRET=""
JITSI_JVB_PORT="20500"
if [ -f "$CENX_DIR/config/config.php" ]; then
    JITSI_DOMAIN="$(php -r '$c = require $argv[1]; echo $c["jitsi"]["domain"] ?? "";' "$CENX_DIR/config/config.php" 2>/dev/null || true)"
    JITSI_SECRET="$(php -r '$c = require $argv[1]; echo $c["jitsi"]["app_secret"] ?? "";' "$CENX_DIR/config/config.php" 2>/dev/null || true)"
fi
if [ -n "${CENX_JITSI:-}" ] && [ "$CENX_JITSI" != "-" ]; then
    JITSI_DOMAIN="$CENX_JITSI"
elif [ "${CENX_JITSI:-}" = "-" ]; then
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
if [ "${CENX_SKIP_APT:-0}" != "1" ]; then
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

# ---------------------------------------------------------------------------
say "$(msg step_copy "$CENX_DIR")"
mkdir -p "$CENX_DIR"
if [ "$SRC_DIR" != "$CENX_DIR" ]; then
    # config/ und var/ einer bestehenden Installation bleiben erhalten
    tar -C "$SRC_DIR" --exclude=./vendor --exclude=./config/config.php --exclude=./var --exclude=./.git -cf - . \
        | tar -C "$CENX_DIR" -xf -
fi
cd "$CENX_DIR"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --optimize-autoloader >>"$LOG" 2>&1
mkdir -p var
chown -R root:root "$CENX_DIR"
chown -R "$WEB_USER":"$WEB_USER" var
chmod 0750 var

# ---------------------------------------------------------------------------
say "$(msg step_mariadb)"
svc enable mariadb || true
svc start mariadb
CONFIG="$CENX_DIR/config/config.php"
if [ -f "$CONFIG" ]; then
    warn "$(msg config_exists)"
    DB_PASS="$(php -r '$c = require $argv[1]; echo $c["database"]["password"];' "$CONFIG")"
    AMI_SECRET="$(php -r '$c = require $argv[1]; echo $c["asterisk"]["ami"]["secret"] ?? "";' "$CONFIG")"
    APP_KEY="$(php -r '$c = require $argv[1]; echo $c["app_key"] ?? "";' "$CONFIG")"
else
    DB_PASS="$(random 32)"
    AMI_SECRET="$(random 32)"
    APP_KEY="$(php "$CENX_DIR/bin/cenx" key:generate)"
fi
[ -n "$AMI_SECRET" ] || AMI_SECRET="$(random 32)"
[ -n "$APP_KEY" ] || APP_KEY="$(php "$CENX_DIR/bin/cenx" key:generate)"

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
    'app_name' => 'CENX',
    'debug' => false,
    'force_secure_cookie' => true,
    'app_key' => '$APP_KEY',
    'var_dir' => '$CENX_DIR/var',
    'asterisk' => [
        'ami' => [
            'host' => '127.0.0.1',
            'port' => 5038,
            'username' => 'cenx',
            'secret' => '$AMI_SECRET',
        ],
        'config_dir' => '$ASTERISK_DIR/cenx',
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
install -d -m 2770 -o "$WEB_USER" -g asterisk "$ASTERISK_DIR/cenx"
for f in pjsip.conf extensions.conf voicemail.conf queues.conf musiconhold.conf res_parking.conf confbridge.conf; do
    [ -f "$ASTERISK_DIR/cenx/$f" ] || install -m 0640 -o "$WEB_USER" -g asterisk /dev/null "$ASTERISK_DIR/cenx/$f"
done
# Startwerte für Transports und RTP, bis das Webinterface sie mit den eigenen Einstellungen ersetzt
for f in transports.conf rtp.conf; do
    [ -f "$ASTERISK_DIR/cenx/$f" ] || install -m 0640 -o "$WEB_USER" -g asterisk "deploy/asterisk/cenx/$f" "$ASTERISK_DIR/cenx/$f"
done
rm -f "$ASTERISK_DIR/cenx/transport-tls.conf"   # Vorgänger, jetzt Teil von transports.conf
# Ansagen und Wartemusik schreibt das Webinterface, Aufzeichnungen schreibt Asterisk;
# die jeweils andere Seite liest (und löscht abgelaufene Aufzeichnungen) über die Gruppe.
install -d -m 0755 /var/lib/cenx
install -d -m 2770 -o "$WEB_USER" -g asterisk /var/lib/cenx/sounds
install -d -m 0755 -o asterisk -g asterisk /var/spool/asterisk/monitor
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/monitor/cenx
# Per Telefon (*77) aufgenommene Ansagen: Asterisk schreibt, das Webinterface übernimmt und löscht
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/cenx-prompts
# Ausgehende E-Mails: Asterisk legt Sprachnachrichten über bin/cenx-sendmail ab,
# das Webinterface Benachrichtigungen; bin/cenx mail:run verschickt per SMTP.
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/cenx-mail
# Fax: Asterisk legt empfangene Faxe in in/ ab, das Webinterface die zu sendenden in out/,
# Asterisk schreibt dort die Ergebnisse; die PDFs liegen im Faxarchiv (bin/cenx fax:run).
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/cenx-fax
install -d -m 2770 -o asterisk -g "$WEB_USER" /var/spool/asterisk/cenx-fax/in
install -d -m 2770 -o "$WEB_USER" -g asterisk /var/spool/asterisk/cenx-fax/out
install -d -m 0750 -o "$WEB_USER" -g "$WEB_USER" /var/lib/cenx/fax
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
if [ ! -s "$ACME_DIR/.well-known/acme-challenge/cenx-id" ]; then
    od -An -N16 -tx1 /dev/urandom | tr -d ' \n' >"$ACME_DIR/.well-known/acme-challenge/cenx-id"
    chmod 0644 "$ACME_DIR/.well-known/acme-challenge/cenx-id"
fi

svc enable asterisk || true
svc restart asterisk || svc start asterisk
for _ in $(seq 1 20); do
    asterisk -rx 'core show version' >/dev/null 2>&1 && break
    sleep 1
done
asterisk -rx 'core show version' >/dev/null 2>&1 || warn "$(msg asterisk_not_ready)"

# ---------------------------------------------------------------------------
say "$(msg step_apache)"
render deploy/apache/cenx.conf.template /etc/apache2/sites-available/cenx.conf APP_DIR "$CENX_DIR"
a2enmod -q ssl rewrite headers proxy proxy_http proxy_wstunnel >>"$LOG" 2>&1
a2dissite -q 000-default >>"$LOG" 2>&1 || true
a2ensite -q cenx >>"$LOG" 2>&1
apache2ctl configtest >>"$LOG" 2>&1 || die "$(msg apache_broken "$LOG")"
svc enable apache2 || true
svc restart apache2 || svc start apache2

# ---------------------------------------------------------------------------
if [ -n "$JITSI_DOMAIN" ]; then
    say "$(msg step_jitsi "$JITSI_DOMAIN")"
    if [ "${CENX_SKIP_APT:-0}" != "1" ]; then
        # Paketquelle des Jitsi-Projekts (signiert)
        install -d -m 0755 /usr/share/keyrings
        curl -fsSL https://download.jitsi.org/jitsi-key.gpg.key \
            | gpg --dearmor --yes -o /usr/share/keyrings/jitsi-keyring.gpg 2>>"$LOG"
        echo 'deb [signed-by=/usr/share/keyrings/jitsi-keyring.gpg] https://download.jitsi.org stable/' \
            > /etc/apt/sources.list.d/jitsi-stable.list
        apt-get update -q >>"$LOG" 2>&1
        # Antworten für die Paket-Einrichtung: eigener Name, vorerst selbst signiert
        # (Let's Encrypt holt danach Einstellungen > Zertifikat für beide Namen),
        # Anmeldung nur mit Token von CENX.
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
install -d -m 0770 -o root -g "$WEB_USER" "$CENX_DIR/var/backups"
render deploy/cron/cenx-backup.template /etc/cron.d/cenx-backup APP_DIR "$CENX_DIR"
chmod 0644 /etc/cron.d/cenx-backup
touch /var/log/cenx-backup.log && chmod 0640 /var/log/cenx-backup.log
# Tägliche Wartung der Telefonanlage (Feiertage, Aufbewahrung der Aufzeichnungen)
render deploy/cron/cenx-telephony.template /etc/cron.d/cenx-telephony APP_DIR "$CENX_DIR" WEB_USER "$WEB_USER"
chmod 0644 /etc/cron.d/cenx-telephony
install -m 0640 -o "$WEB_USER" -g adm /dev/null /var/log/cenx-telephony.log 2>/dev/null \
    || touch /var/log/cenx-telephony.log
install -m 0640 -o "$WEB_USER" -g adm /dev/null /var/log/cenx-mesh.log 2>/dev/null \
    || touch /var/log/cenx-mesh.log
cat > /etc/logrotate.d/cenx-backup <<'ROTATE'
/var/log/cenx-backup.log {
    weekly
    rotate 8
    compress
    missingok
    notifempty
}
ROTATE
for dir in /etc/php/*/apache2/conf.d; do
    [ -d "$dir" ] && install -m 0644 deploy/php/cenx.ini "$dir/90-cenx.ini"
done
svc enable cron || true
svc start cron || true
svc reload apache2 || true

# ---------------------------------------------------------------------------
say "$(msg step_helper)"
# Das Webinterface (www-data) darf über sudo genau drei feste Befehle als root starten.
render deploy/system/cenx-system.template /usr/local/sbin/cenx-system APP_DIR "$CENX_DIR"
chown root:root /usr/local/sbin/cenx-system
chmod 0755 /usr/local/sbin/cenx-system
chmod 0755 "$CENX_DIR/bin/cenx-system"
install -m 0440 -o root -g root deploy/system/sudoers /etc/sudoers.d/cenx.tmp
if visudo -cf /etc/sudoers.d/cenx.tmp >>"$LOG" 2>&1; then
    mv /etc/sudoers.d/cenx.tmp /etc/sudoers.d/cenx
else
    rm -f /etc/sudoers.d/cenx.tmp
    warn "$(msg sudoers_invalid)"
fi
# Erneuerung der Zertifikate: certbot bringt einen systemd-Timer mit
svc enable certbot.timer || true
if [ -n "$JITSI_DOMAIN" ]; then
    # Teilnehmerzahl, Token-Zugang, Medien-Port und Firmenlogo in Jitsi eintragen
    /usr/local/sbin/cenx-system jitsi-apply >>"$LOG" 2>&1 || warn "$(msg jitsi_apply_failed "$LOG")"
fi

# ---------------------------------------------------------------------------
say "$(msg step_unlock)"
TOKEN="$(runuser -u "$WEB_USER" -- php -r '
    require $argv[1] . "/vendor/autoload.php";
    if (is_file($argv[1] . "/var/installed.lock")) { exit(3); }
    echo (new Cenx\Installer\InstallState($argv[1] . "/var"))->createToken();
' "$CENX_DIR")" || {
    say "$(msg already_installed)"
    runuser -u "$WEB_USER" -- php "$CENX_DIR/bin/cenx" migrate
    # Transports, NAT und RTP aus den gespeicherten Einstellungen neu erzeugen
    runuser -u "$WEB_USER" -- php "$CENX_DIR/bin/cenx" asterisk:apply --force \
        || warn "$(msg apply_failed)"
    svc restart asterisk || true
    exit 0
}

IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
cat <<DONE

$(printf '\033[1;32m')$(msg done_title)$(printf '\033[0m')

$(msg done_open)

    https://${IP:-<server-ip>}/install?token=$TOKEN&lang=$CENX_LANG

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
