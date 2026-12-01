# SIP.js (WebRTC-Softphone des Webclients)

`sip-0.21.2.min.js` ist [SIP.js](https://github.com/onsip/SIP.js) 0.21.2 (MIT-Lizenz, siehe `LICENSE.md`),
unverändert aus dem npm-Paket zu einer Datei gebündelt. Die Datei liegt im Repository, damit die
Anlage ohne Build-Schritt und ohne Zugriff auf fremde Server (CSP `script-src 'self'`) läuft.

Neu erzeugen, z. B. für ein Update:

```bash
npm pack sip.js@0.21.2 && tar xzf sip.js-0.21.2.tgz
echo 'export * from "./package/lib/index.js";' > entry.js
npx esbuild@0.24.0 entry.js --bundle --format=iife --global-name=SIP --minify --target=es2019 --outfile=sip.min.js
```

Danach die erste Zeile (Lizenzhinweis) wieder voranstellen und die Versionsnummer im Dateinamen
und in `templates/webclient/app.php` anpassen.
