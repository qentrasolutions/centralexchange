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
                'label' => 'S3-kompatibler Cloudspeicher',
                'hint' => 'AWS S3, Hetzner Object Storage, Wasabi, IONOS, MinIO, Backblaze B2 …',
                'fields' => [
                    'endpoint' => [
                        'label' => 'Endpunkt', 'kind' => 'text', 'required' => true,
                        'placeholder' => 'https://fsn1.your-objectstorage.com',
                    ],
                    'region' => ['label' => 'Region', 'kind' => 'text', 'placeholder' => 'eu-central-1'],
                    'bucket' => ['label' => 'Bucket', 'kind' => 'text', 'required' => true],
                    'prefix' => [
                        'label' => 'Ordner im Bucket', 'kind' => 'text', 'placeholder' => 'cenx',
                        'help' => 'optional',
                    ],
                    'access_key' => ['label' => 'Access Key', 'kind' => 'text', 'required' => true],
                    'secret_key' => ['label' => 'Secret Key', 'kind' => 'secret', 'required' => true],
                    'path_style' => [
                        'label' => 'Pfad-Adressierung (für MinIO und die meisten Anbieter außer AWS nötig)',
                        'kind' => 'checkbox', 'default' => '1',
                    ],
                ],
            ],
            'webdav' => [
                'label' => 'WebDAV / Nextcloud',
                'hint' => 'Nextcloud, ownCloud, NAS mit WebDAV. Bei Nextcloud ein App-Passwort verwenden.',
                'fields' => [
                    'url' => [
                        'label' => 'Adresse des Ordners', 'kind' => 'text', 'required' => true,
                        'placeholder' => 'https://cloud.example.at/remote.php/dav/files/benutzer/Backups/CENX/',
                    ],
                    'username' => ['label' => 'Benutzername', 'kind' => 'text'],
                    'password' => ['label' => 'Passwort', 'kind' => 'secret'],
                    'verify_tls' => [
                        'label' => 'Zertifikat prüfen (nur für selbst signierte Zertifikate im internen Netz aus)',
                        'kind' => 'checkbox', 'default' => '1',
                    ],
                ],
            ],
            'sftp' => [
                'label' => 'SFTP',
                'hint' => 'Linux-Server, NAS, Hetzner Storage Box. Das Verzeichnis wird bei Bedarf angelegt. Der '
                    . 'Host-Schlüssel wird beim Speichern abgerufen und danach bei jeder Verbindung geprüft.',
                'fields' => [
                    'host' => ['label' => 'Server', 'kind' => 'text', 'required' => true, 'placeholder' => 'nas.local'],
                    'port' => ['label' => 'Port', 'kind' => 'number', 'default' => '22'],
                    'username' => ['label' => 'Benutzername', 'kind' => 'text', 'required' => true],
                    'password' => ['label' => 'Passwort', 'kind' => 'secret', 'required' => true],
                    'path' => [
                        'label' => 'Verzeichnis', 'kind' => 'text', 'required' => true,
                        'placeholder' => '/backup/cenx',
                    ],
                    'host_key' => [
                        'label' => 'Fingerabdruck des Host-Schlüssels (SHA256)', 'kind' => 'text',
                        'placeholder' => 'SHA256:…',
                        'help' => 'empfohlen; ermitteln mit: ssh-keyscan server | ssh-keygen -lf -',
                    ],
                    // Vom Server beim Speichern geholt, nicht im Formular.
                    'known_hosts' => ['label' => 'Host-Schlüssel', 'kind' => 'internal'],
                ],
            ],
            'smb' => [
                'label' => 'Windows-Freigabe / NAS (SMB)',
                'hint' => 'SMB 2/3 im internen Netz. Das Verzeichnis muss in der Freigabe bereits existieren.',
                'fields' => [
                    'server' => [
                        'label' => 'Server', 'kind' => 'text', 'required' => true, 'placeholder' => 'nas.local',
                    ],
                    'share' => ['label' => 'Freigabe', 'kind' => 'text', 'required' => true, 'placeholder' => 'backup'],
                    'directory' => [
                        'label' => 'Verzeichnis in der Freigabe', 'kind' => 'text', 'placeholder' => 'cenx',
                        'help' => 'optional',
                    ],
                    'username' => ['label' => 'Benutzername', 'kind' => 'text', 'required' => true],
                    'password' => ['label' => 'Passwort', 'kind' => 'secret', 'required' => true],
                    'domain' => ['label' => 'Domäne / Arbeitsgruppe', 'kind' => 'text', 'help' => 'optional'],
                ],
            ],
            'directory' => [
                'label' => 'Verzeichnis auf dem Server (NFS, USB-Platte)',
                'hint' => 'Eingehängtes Netzlaufwerk, z. B. NFS per /etc/fstab. Erlaubt unter '
                    . '/mnt, /media, /srv, /backup und /var/backups.',
                'fields' => [
                    'path' => [
                        'label' => 'Verzeichnis', 'kind' => 'text', 'required' => true,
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
