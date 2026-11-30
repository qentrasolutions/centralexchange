<?php

declare(strict_types=1);

namespace CentralExchange\Asterisk;

use CentralExchange\Pbx\EngineStatus;
use CentralExchange\Pbx\PbxEngine;
use RuntimeException;
use Throwable;

/**
 * Live-Status von Asterisk über AMI (F-UI-04). Ist Asterisk nicht
 * erreichbar, meldet das Dashboard „nicht verbunden“ statt eines Fehlers.
 */
final class AsteriskEngine implements PbxEngine
{
    public function __construct(private readonly AmiClient $ami)
    {
    }

    public function status(): EngineStatus
    {
        try {
            $this->ami->connect();
            $core = $this->ami->action('CoreStatus');
            $settings = $this->ami->action('CoreSettings');
            $endpoints = $this->ami->listAction('PJSIPShowEndpoints');
            $registrations = $this->ami->listAction('PJSIPShowRegistrationsOutbound');
        } catch (Throwable) {
            return new EngineStatus(false, services: ['asterisk' => false]);
        }

        $registeredExtensions = 0;
        $reachableTrunks = [];
        foreach ($endpoints as $endpoint) {
            $name = $endpoint['ObjectName'] ?? '';
            $online = ($endpoint['DeviceState'] ?? 'Unavailable') !== 'Unavailable';
            if (str_starts_with($name, 'cx-trunk-')) {
                $reachableTrunks[$name] = $online;
            } elseif ($online) {
                $registeredExtensions++;
            }
        }
        // Trunks mit Registrierung zählen nur, wenn sie registriert sind.
        foreach ($registrations as $registration) {
            $endpoint = preg_replace('/-reg$/', '', $registration['ObjectName'] ?? '') ?? '';
            if (isset($reachableTrunks[$endpoint])) {
                $reachableTrunks[$endpoint] = $reachableTrunks[$endpoint]
                    && ($registration['Status'] ?? '') === 'Registered';
            }
        }

        return new EngineStatus(
            true,
            registeredEndpoints: $registeredExtensions,
            registeredTrunks: count(array_filter($reachableTrunks)),
            activeCalls: (int) ($core['CoreCurrentCalls'] ?? 0),
            services: ['asterisk' => true],
            // "20.6.0~dfsg+~cs6…" der Distributionspakete auf "20.6.0" kürzen
            version: 'Asterisk ' . preg_replace('/[~+-].*$/', '', $settings['AsteriskVersion'] ?? ''),
        );
    }

    public function reload(): void
    {
        $this->ami->connect();
        foreach (['res_pjsip.so', 'pbx_config.so', 'app_voicemail.so'] as $module) {
            $response = $this->ami->action('Reload', ['Module' => $module]);
            if (($response['Response'] ?? '') !== 'Success') {
                $reason = $response['Message'] ?? '';
                throw new RuntimeException("Asterisk-Reload von {$module} fehlgeschlagen: {$reason}");
            }
        }
    }
}
