# shellcheck shell=bash
# Texte von install.sh auf Deutsch. Platzhalter wie bei printf: %s.
# Neue Sprache: Datei kopieren, LANG_NAME und alle Werte übersetzen.
LANG_NAME="Deutsch"
declare -gA MSG=(
    [abort]="Abbruch in Zeile %s. Details: %s"
    [need_root]="Bitte als root ausführen (sudo ./install.sh)."
    [wrong_dir]="install.sh muss im CENX-Verzeichnis liegen."
    [untested_os]="Getestet ist Ubuntu 24.04 LTS. %s kann funktionieren, ist aber nicht geprüft."
    [step_packages]="Pakete installieren (Apache, PHP, MariaDB, Asterisk, certbot, Firewall) – das dauert ein paar Minuten"
    [no_asterisk]="Asterisk ist in den Paketquellen nicht verfügbar. Bei Ubuntu bitte 'universe' aktivieren."
    [no_german_prompts]="Deutsche Ansagen nicht verfügbar, Asterisk spricht Englisch."
    [step_copy]="Anwendung nach %s kopieren"
    [step_mariadb]="MariaDB einrichten"
    [config_exists]="config/config.php existiert bereits – Zugangsdaten werden übernommen."
    [step_config]="Konfiguration schreiben"
    [step_asterisk]="Asterisk einrichten"
    [asterisk_not_ready]="Asterisk antwortet noch nicht. Der Installer prüft das noch einmal."
    [step_apache]="Apache mit HTTPS einrichten"
    [apache_broken]="Apache-Konfiguration fehlerhaft, siehe %s"
    [step_backup]="Backup-Dienst einrichten"
    [step_helper]="Systemhelfer für Zertifikat und Firewall einrichten"
    [sudoers_invalid]="sudoers-Regel für CENX ungültig – Zertifikat und Firewall lassen sich nicht im Webinterface verwalten."
    [step_unlock]="Web-Installer freischalten"
    [already_installed]="CENX ist bereits eingerichtet – Update abgeschlossen."
    [apply_failed]="Asterisk-Konfiguration konnte nicht neu erzeugt werden, siehe Dashboard."
    [done_title]="CENX ist installiert."
    [done_open]="Jetzt im Browser öffnen und die Einrichtung abschließen:"
    [done_cert]="Der Browser warnt beim ersten Aufruf vor dem selbst signierten Zertifikat.
Ein echtes Zertifikat (Let's Encrypt) gibt es danach im Webinterface unter
Einstellungen > Zertifikat, NAT und Firewall unter Einstellungen > Netzwerk."
    [done_ports]="Im Router auf diesen Server weiterleiten (für Telefone von außen):"
    [port_acme]="Let's Encrypt"
    [port_web]="Webinterface, WebRTC"
    [port_sip]="SIP (Telefone, Provider)"
    [port_sips]="SIP über TLS"
    [port_rtp]="Sprache (RTP)"
    [done_log]="Protokoll dieser Installation: %s"
    [ask_jitsi]="Videokonferenzen: Jitsi Meet kann gleich mitinstalliert werden. Es braucht einen eigenen Namen
(z. B. meet.firma.at), der im DNS auf diesen Server zeigt."
    [ask_jitsi_prompt]="Name für Jitsi Meet (leer = nicht installieren):"
    [jitsi_bad_domain]="'%s' ist kein gültiger Name für Jitsi Meet (Beispiel: meet.firma.at)."
    [step_jitsi]="Jitsi Meet für Videokonferenzen einrichten (%s)"
    [jitsi_failed]="Jitsi Meet konnte nicht installiert werden, siehe %s"
    [jitsi_apply_failed]="Jitsi Meet konnte nicht an CENX angepasst werden, siehe %s. Später unter Einstellungen > Videokonferenzen speichern."
    [port_jitsi]="Videokonferenzen (Jitsi)"
    [done_jitsi]="Videokonferenzen: https://%s ist eingerichtet. Ein echtes Zertifikat für beide Namen gibt es
unter Einstellungen > Zertifikat, Teilnehmerzahl und Gäste unter Einstellungen > Videokonferenzen."
)
