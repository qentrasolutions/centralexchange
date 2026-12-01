<?php

declare(strict_types=1);

namespace Cenx\Backup\Target;

/**
 * Beschreibung der Zieltypen: Felder für das Formular und Prüfung der Eingaben.
 * Felder vom Typ secret werden verschlüsselt gespeichert und nie angezeigt.
 */
final class TargetTypes
{
    /**
     * @return array<string, array{label: string, hint: string, fields: array<string, array{
     *     label: string, kind: string, required?: bool, placeholder?: string, default?: string, help?: string
     * }>}>
     */
    public static function all(): array
    {
        return [
            's3' => [
                'label' => t('S3-kompatibler Cloudspeicher'),
                'hint' => t('AWS S3, Hetzner Object Storage, Wasabi, IONOS, MinIO, Backblaze B2 …'),
                'fields' => [
                    'endpoint' => [
                        'label' => t('Endpunkt'), 'kind' => 'text', 'required' => true,
                        'placeholder' => 'https://fsn1.your-objectstorage.com',
                    ],
                    'region' => ['label' => t('Region'), 'kind' => 'text', 'placeholder' => 'eu-central-1'],
                    'bucket' => ['label' => t('Bucket'), 'kind' => 'text', 'required' => true],
                    'prefix' => [
                        'label' => t('Ordner im Bucket'), 'kind' => 'text', 'placeholder' => 'cenx',
                        'help' => t('optional'),
                    ],
                    'access_key' => ['label' => t('Access Key'), 'kind' => 'text', 'required' => true],
                    'secret_key' => ['label' => t('Secret Key'), 'kind' => 'secret', 'required' => true],
                    'path_style' => [
                        'label' => t('Pfad-Adressierung (für MinIO und die meisten Anbieter außer AWS nötig)'),
                        'kind' => 'checkbox', 'default' => '1',
                    ],
                ],
            ],
            'webdav' => [
                'label' => t('WebDAV / Nextcloud'),
                'hint' => t('Nextcloud, ownCloud, NAS mit WebDAV. Bei Nextcloud ein App-Passwort verwenden.'),
                'fields' => [
                    'url' => [
                        'label' => t('Adresse des Ordners'), 'kind' => 'text', 'required' => true,
                        'placeholder' => 'https://cloud.example.at/remote.php/dav/files/benutzer/Backups/CENX/',
                    ],
                    'username' => ['label' => t('Benutzername'), 'kind' => 'text'],
                    'password' => ['label' => t('Passwort'), 'kind' => 'secret'],
                    'verify_tls' => [
                        'label' => t('Zertifikat prüfen (nur für selbst signierte Zertifikate im internen Netz aus)'),
                        'kind' => 'checkbox', 'default' => '1',
                    ],
                ],
            ],
            'sftp' => [
                'label' => t('SFTP'),
                'hint' => t(
                    'Linux-Server, NAS, Hetzner Storage Box. Das Verzeichnis wird bei Bedarf angelegt. Der '
                    . 'Host-Schlüssel wird beim Speichern abgerufen und danach bei jeder Verbindung geprüft.',
                ),
                'fields' => [
                    'host' => [
                        'label' => t('Server'), 'kind' => 'text', 'required' => true, 'placeholder' => 'nas.local',
                    ],
                    'port' => ['label' => t('Port'), 'kind' => 'number', 'default' => '22'],
                    'username' => ['label' => t('Benutzername'), 'kind' => 'text', 'required' => true],
                    'password' => ['label' => t('Passwort'), 'kind' => 'secret', 'required' => true],
                    'path' => [
                        'label' => t('Verzeichnis'), 'kind' => 'text', 'required' => true,
                        'placeholder' => '/backup/cenx',
                    ],
                    'host_key' => [
                        'label' => t('Fingerabdruck des Host-Schlüssels (SHA256)'), 'kind' => 'text',
                        'placeholder' => 'SHA256:…',
                        'help' => t('empfohlen; ermitteln mit: ssh-keyscan server | ssh-keygen -lf -'),
                    ],
                    // Vom Server beim Speichern geholt, nicht im Formular.
                    'known_hosts' => ['label' => t('Host-Schlüssel'), 'kind' => 'internal'],
                ],
            ],
            'smb' => [
                'label' => t('Windows-Freigabe / NAS (SMB)'),
                'hint' => t('SMB 2/3 im internen Netz. Das Verzeichnis muss in der Freigabe bereits existieren.'),
                'fields' => [
                    'server' => [
                        'label' => t('Server'), 'kind' => 'text', 'required' => true, 'placeholder' => 'nas.local',
                    ],
                    'share' => [
                        'label' => t('Freigabe'), 'kind' => 'text', 'required' => true, 'placeholder' => 'backup',
                    ],
                    'directory' => [
                        'label' => t('Verzeichnis in der Freigabe'), 'kind' => 'text', 'placeholder' => 'cenx',
                        'help' => t('optional'),
                    ],
                    'username' => ['label' => t('Benutzername'), 'kind' => 'text', 'required' => true],
                    'password' => ['label' => t('Passwort'), 'kind' => 'secret', 'required' => true],
                    'domain' => ['label' => t('Domäne / Arbeitsgruppe'), 'kind' => 'text', 'help' => t('optional')],
                ],
            ],
            'directory' => [
                'label' => t('Verzeichnis auf dem Server (NFS, USB-Platte)'),
                'hint' => t(
                    'Eingehängtes Netzlaufwerk, z. B. NFS per /etc/fstab. Erlaubt unter '
                    . '/mnt, /media, /srv, /backup und /var/backups.',
                ),
                'fields' => [
                    'path' => [
                        'label' => t('Verzeichnis'), 'kind' => 'text', 'required' => true,
                        'placeholder' => '/mnt/nas/cenx',
                    ],
                ],
            ],
        ];
    }

    public static function exists(string $type): bool
    {
        return isset(self::all()[$type]);
    }

    public static function label(string $type): string
    {
        return self::all()[$type]['label'] ?? $type;
    }
}
