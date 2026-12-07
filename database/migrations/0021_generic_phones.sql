-- Generische Telefone (Hersteller „Generisch / andere Marke“)
--
-- Für SIP-Telefone anderer Marken: TX9 erzeugt keine Konfiguration, zeigt aber
-- Server, Port, Verbindung und Zugangsdaten zum Eintragen von Hand. Die
-- Verbindung (udp/tcp/tls) bleibt wie bei allen Telefonen in phones.transport;
-- daraus ergibt sich auch die SRTP-Pflicht der Nebenstelle.
ALTER TABLE phones
    MODIFY COLUMN vendor ENUM('yealink', 'snom', 'grandstream', 'generic') NOT NULL;
