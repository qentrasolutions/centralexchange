<?php
/**
 * Einfache Strich-Symbole (24×24), eigene Zeichnung, keine Fremd-Icons.
 *
 * @var string $name
 */
$paths = [
    'dashboard' => 'M3 3h8v8H3zM13 3h8v5h-8zM13 10h8v11h-8zM3 13h8v8H3z',
    'phone' => 'M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z',
    'extension' => 'M7 2h10v20H7zM10 18h4M10 6h4',
    'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6',
    'groups' => 'M8 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM2 20c0-3 3-5 6-5s6 2 6 5M17 11a3 3 0 1 0 0-6M22 20c0-3-2-5-5-5',
    'contacts' => 'M4 3h14v18H4zM20 7v2M20 13v2M11 11a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5zM7 17c0-2 2-3 4-3s4 1 4 3',
    'trunk' => 'M3 12h18M3 6h18M3 18h18M7 4v4M17 16v4M12 10v4',
    'inbound' => 'M20 4L10 14M10 7v7h7M4 20h16',
    'outbound' => 'M10 14L20 4M13 4h7v7M4 20h16',
    'ivr' => 'M6 4h3v3H6zM15 4h3v3h-3zM6 10.5h3v3H6zM15 10.5h3v3h-3zM10.5 17h3v3h-3zM10.5 4h3v3h-3zM10.5 10.5h3v3h-3z',
    'ring' => 'M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4',
    'queue' => 'M4 6h16M4 12h11M4 18h7M19 15v6M16 18h6',
    'paging' => 'M3 10v4h3l6 4V6L6 10zM16 8a5 5 0 0 1 0 8M19 5a9 9 0 0 1 0 14',
    'fax' => 'M7 9V3h10v6M5 9h14a2 2 0 0 1 2 2v6h-4v4H7v-4H3v-6a2 2 0 0 1 2-2zM7 14h10v7H7zM17 12h.01',
    'parking' => 'M5 3h9a5 5 0 0 1 0 10H9v8H5zM9 7v2h5a1 1 0 0 0 0-2z',
    'conference' => 'M12 3a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM4 9a2.5 2.5 0 1 0 0 5M20 9a2.5 2.5 0 1 0 0 5M7 21v-3a5 5 0 0 1 10 0v3M1 20v-1.5A3 3 0 0 1 4 16M23 20v-1.5A3 3 0 0 0 20 16',
    'bridge' => 'M3 18V9l4-3 4 3v9M13 18V9l4-3 4 3v9M11 12h2M2 18h20',
    'mesh' => 'M5 6a2 2 0 1 0 0 .01M19 6a2 2 0 1 0 0 .01M12 19a2 2 0 1 0 0 .01M7 6h10M6 8l5 9M18 8l-5 9',
    'record' => 'M12 16a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM12 12a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM8 22h8',
    'backup' => 'M4 6c0-2 16-2 16 0v12c0 2-16 2-16 0zM4 6c0 2 16 2 16 0M4 12c0 2 16 2 16 0',
    'calllog' => 'M5 4h14v16H5zM8 8h8M8 12h8M8 16h5',
    'reports' => 'M4 20V10M10 20V4M16 20v-7M22 20H2',
    'settings' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2',
    'menu' => 'M3 6h18M3 12h18M3 18h18',
    'update' => 'M4 12a8 8 0 0 1 14-5l2 2M20 4v5h-5M20 12a8 8 0 0 1-14 5l-2-2M4 20v-5h5',
    'link' => 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
    'help' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.7M12 17h.01',
    'logout' => 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
    'moon' => 'M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z',
    'sun' => 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
    'design' => 'M3 4h18v16H3zM3 9h18M9 9v11M13 13h4M13 16h3',
    'shield' => 'M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5z',
    'events' => 'M12 2l10 18H2zM12 9v5M12 17h.01',
    'activity' => 'M3 12h4l3-8 4 16 3-8h4',
    // Webclient
    'voicemail' => 'M6.5 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM17.5 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM6.5 15.5h11',
    'chat' => 'M4 4h16v12H9l-5 4z',
    'video' => 'M3 6h12v12H3zM15 10l6-3v10l-6-3',
    'reception' => 'M3 20h18M5 20v-4h14v4M12 8a6 6 0 0 0-6 6h12a6 6 0 0 0-6-6zM12 5v3M10 5h4',
    'alarm' => 'M12 21a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM12 9v4l2.5 2M3 6l3-3M21 6l-3-3',
    'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2',
    'search' => 'M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15zM16 16l5 5',
];
$d = $paths[$name] ?? $paths['dashboard'];
?>
<svg class="icon" data-icon="<?= e(isset($paths[$name]) ? $name : 'dashboard') ?>" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="<?= e($d) ?>"/></svg>
