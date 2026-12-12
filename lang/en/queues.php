<?php

// Englisch: Warteschlangen mit Rückruf, Live-Ansicht (Admin und Webclient).

return [
    // Admin: Warteschlange bearbeiten
    'Live-Ansicht' => 'Live view',
    'Rückruf' => 'Callback',
    'Voraussichtliche Wartezeit ansagen' => 'Announce estimated wait time',
    'Asterisk schätzt die Wartezeit aus den letzten Gesprächen und sagt sie mit der Position an.'
        => 'Asterisk estimates the wait time from recent calls and announces it with the position.',
    'Rückruf statt Warten anbieten' => 'Offer a callback instead of waiting',
    'Wer wartet, drückt eine Taste und legt auf. Der Platz in der Schlange bleibt erhalten: '
        . 'Ist der Anrufer an der Reihe, klingelt es beim Agenten, und die Anlage wählt dann die '
        . 'Nummer des Anrufers.'
        => 'Callers press a key and hang up. They keep their place in the queue: when it is their turn, '
        . 'an agent\'s phone rings and the system then dials the caller\'s number.',
    'Taste' => 'Key',
    'Angebot alle … Sekunden' => 'Offer every … seconds',
    'Der Anrufer bleibt dabei in der Schlange. Die Taste wirkt während der ganzen Wartezeit. Mit '
        . 'einer wiederkehrenden Ansage wechseln sich beide ab.'
        => 'The caller stays in the queue meanwhile. The key works during the whole wait. With a recurring '
        . 'announcement, both alternate.',
    'Ansage mit dem Angebot' => 'Offer announcement',
    '– Systemansage –' => '– system prompt –',
    'z. B. „Wenn Sie zurückgerufen werden möchten, drücken Sie die 1.“'
        => 'e.g. "If you would like us to call you back, press 1."',
    'Bestätigung nach der Anforderung' => 'Confirmation after the request',
    'z. B. „Vielen Dank, wir rufen Sie zurück, sobald Sie an der Reihe sind.“'
        => 'e.g. "Thank you, we will call you back as soon as it is your turn."',
    'Versuche, den Anrufer zu erreichen' => 'Attempts to reach the caller',
    'Pause zwischen den Versuchen (Sekunden)' => 'Pause between attempts (seconds)',
    'Rückruf verfällt nach … Minuten ohne freien Agenten' => 'Callback expires after … minutes without a free agent',
    'Rückruf erlaubt nach' => 'Callbacks allowed to',
    'Rufnummer beim Rückruf' => 'Caller ID for callbacks',
    'Taste {key}' => 'Key {key}',

    // Live-Ansicht
    'Pause' => 'Break',
    'frei' => 'available',
    'im Gespräch' => 'on a call',
    'klingelt' => 'ringing',
    'hält ein Gespräch' => 'call on hold',
    'Dieser Rückruf lässt sich gerade nicht ändern.' => 'This callback cannot be changed right now.',
    'Der Rückruf wurde abgebrochen.' => 'The callback was cancelled.',
    'Der Rückruf wird gleich erneut versucht.' => 'The callback will be retried shortly.',
    'Agent nicht gefunden.' => 'Agent not found.',
    'Teamleitung' => 'Team lead',
    '{agent} ist pausiert und bekommt keine Anrufe dieser Schlange.'
        => '{agent} is on a break and gets no calls from this queue.',
    '{agent} bekommt wieder Anrufe.' => '{agent} gets calls again.',
    'angefordert' => 'requested',
    'wartet in der Schlange' => 'waiting in queue',
    'wird zurückgerufen' => 'calling back',
    'neuer Versuch geplant' => 'retry scheduled',
    'nicht erreicht' => 'not reached',
    'Asterisk konnte den Rückruf nicht einreihen: {error}' => 'Asterisk could not queue the callback: {error}',
    'Verfallen: In {minutes} Minuten war kein Agent frei.' => 'Expired: no agent was free within {minutes} minutes.',
    'Der Platzhalter in der Schlange wurde beendet.' => 'The placeholder in the queue was ended.',
    'Keine Rückmeldung von Asterisk.' => 'No response from Asterisk.',
    'Besetzt.' => 'Busy.',
    'Nicht angenommen.' => 'Not answered.',
    'Der Agent hat aufgelegt, bevor der Anrufer abgehoben hat.' => 'The agent hung up before the caller answered.',
    'Nummer nicht erreichbar oder nicht erlaubt.' => 'Number unreachable or not allowed.',
    'Nicht verbunden ({status}).' => 'Not connected ({status}).',
    'Aktualisiert sich alle 3 Sekunden.' => 'Refreshes every 3 seconds.',
    'Asterisk ist nicht verbunden. Die Live-Werte fehlen, Rückrufe werden erst danach eingereiht.'
        => 'Asterisk is not connected. Live values are missing; callbacks are queued once it is back.',
    'Es gibt noch keine Warteschlangen.' => 'There are no queues yet.',
    'Rückruf mit Taste {key}' => 'Callback with key {key}',
    'ohne Rückruf' => 'no callback',
    'wartend' => 'waiting',
    'längste Wartezeit' => 'longest wait',
    'Rückrufe offen' => 'open callbacks',
    'Agenten frei' => 'agents free',
    'Ø Wartezeit' => 'avg. wait',
    'angenommen / aufgelegt' => 'answered / abandoned',
    'Niemand wartet.' => 'Nobody is waiting.',
    'Anrufer' => 'Caller',
    'Wartet seit' => 'Waiting for',
    'Agenten' => 'Agents',
    'Kein Agent angemeldet.' => 'No agent logged in.',
    'Agent' => 'Agent',
    'Letztes Gespräch' => 'Last call',
    'fest' => 'static',
    'Pausieren' => 'Pause',
    'Rückrufe' => 'Callbacks',
    'offen und der letzten 24 Stunden' => 'open and from the last 24 hours',
    'Noch keine Rückrufe. Anrufer fordern sie in der Schlange per Taste an, sobald „Rückruf statt Warten '
        . 'anbieten“ eingeschaltet ist.'
        => 'No callbacks yet. Callers request them in the queue with a key once "Offer a callback instead of '
        . 'waiting" is on.',
    'Angefordert' => 'Requested',
    'an Platz {position} eingereiht' => 'queued at position {position}',
    'nächster Versuch in {time}' => 'next attempt in {time}',
    'nach {time} Wartezeit' => 'after waiting {time}',
    'Jetzt erneut' => 'Retry now',

    // Webclient
    'Pause in {name}: keine Anrufe, Sie bleiben angemeldet.'
        => 'Break in {name}: no calls, you stay logged in.',
    'Sie bekommen wieder Anrufe aus {name}.' => 'You get calls from {name} again.',
    '{count} Rückrufe offen' => '{count} open callbacks',
    '{waiting} wartend, längste Wartezeit {wait}, {free} von {agents} Agenten frei'
        => '{waiting} waiting, longest wait {wait}, {free} of {agents} agents free',
];
