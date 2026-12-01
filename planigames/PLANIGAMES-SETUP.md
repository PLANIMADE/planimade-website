# PLANIGAMES — Website & Admin (für All-Inkl / KAS)

Eine eigenständige Website für dein Indie-Studio **PLANIGAMES** mit
Studio-Vorstellung, Spielen, frei baubaren Game-Seiten und Devlog/Patch
Notes. Inhalte pflegst du komplett im Browser über ein **eigenes
PHP-Dashboard**, das direkt auf deinem All-Inkl-Webspace läuft — ohne
GitHub, ohne Netlify, ohne Code anzufassen.

---

## Was drin ist

| Datei / Ordner            | Wofür                                                            |
|---------------------------|-----------------------------------------------------------------|
| `index.html`              | Studio-Startseite                                               |
| `games.html`              | Übersicht aller Spiele                                          |
| `game.php`               | Detailseite eines Spiels — aus frei platzierbaren **Blöcken**   |
| `devlog.php`             | Devlog & Patch Notes (Liste + Einzelbeitrag)                   |
| `admin/`                  | **PHP-Login-Dashboard** (das CMS)                              |
| `admin/schema.php`        | Definiert alle Felder & den Block-Baukasten (Single Source)    |
| `data/*.json`             | Deine Inhalte (Studio, Spiele, Patch Notes)                   |
| `data/auth.php`           | Wird beim ersten Login erzeugt (Passwort-Hash) — bleibt am Server |
| `media/`                  | Hochgeladene Bilder & Videos                                  |
| `assets/`                 | Gemeinsames CSS & JavaScript der Website                       |

---

## Schritt 1 – Dateien auf All-Inkl hochladen (FTP / KAS)

1. In **KAS** (https://kas.all-inkl.com) einloggen.
2. FTP-Zugangsdaten findest du unter **FTP → FTP-Accounts** (oder einen
   neuen anlegen). Damit verbindest du dich z. B. mit **FileZilla**:
   - Server: dein FTP-Host (z. B. `wXXXXXX.kasserver.com`)
   - Benutzer / Passwort: dein FTP-Account
3. Lade den **kompletten Inhalt des Ordners `planigames/`** in das
   Web-Verzeichnis der Domain `planigames.de` hoch. Das ist meist
   `/` bzw. der in KAS unter **Domain → planigames.de** eingestellte
   **Dokumenten-Pfad** (oft etwas wie `/planigames.de/`).
   > Wichtig: Es soll **der Inhalt** von `planigames/` direkt im
   > Domain-Root liegen — also `index.html`, `admin/`, `data/`, `media/`,
   > `assets/` direkt dort. Nicht den Ordner `planigames` selbst.
4. PHP muss für die Domain aktiv sein (bei All-Inkl Standard; ggf. unter
   **Domain → PHP-Version** eine aktuelle Version wählen, z. B. PHP 8.x).

## Schritt 2 – Schreibrechte prüfen

Das Dashboard schreibt deine Inhalte direkt in `data/` und Uploads nach
`media/`. Bei All-Inkl sind selbst hochgeladene Dateien normalerweise
schreibbar. Falls Speichern/Upload fehlschlägt, im FTP-Programm die
**Schreibrechte (CHMOD) auf 755 (Ordner) bzw. 644 (Dateien)** setzen —
für `data/` und `media/` ggf. **775**.

## Schritt 3 – Admin einrichten

1. Öffne **`https://planigames.de/admin/`**.
2. Beim **allerersten Mal** legst du dein **Passwort** fest (min. 8
   Zeichen). Es wird verschlüsselt in `data/auth.php` gespeichert.
3. Danach loggst du dich immer mit diesem Passwort ein.

> Passwort vergessen? Lösche per FTP die Datei `data/auth.php` — beim
> nächsten Aufruf von `/admin/` kannst du ein neues Passwort setzen.

## Schritt 4 – Loslegen

- **Studio & Startseite:** Texte, Über-uns, Team, Kontakt, Logo, Footer.
- **Spiele:** neues Spiel anlegen, Slug + Akzentfarbe wählen, Seite aus
  **Blöcken** bauen (Drag-frei per ↑/↓ sortieren, ✕ löschen, ▾ einklappen).
- **Devlog & Patch Notes:** Beiträge schreiben, Spiel zuordnen, Version
  setzen.
- **Speichern** → die Änderung ist **sofort live** auf der Website.

## Update einspielen (bestehende Website)

1. Per FTP **alles aus `planigames/` hochladen und überschreiben – außer den
   Ordnern `data/` und `media/`**. Dort liegen deine echten Inhalte, Zugänge und
   Bilder; die bleiben unangetastet.
2. **Einzige Ausnahme:** die Datei **`data/.htaccess`** einmal mit hochladen (falls
   noch nicht auf dem Server). Sie sperrt interne Daten wie Passwörter,
   Postfach-Zugänge und die Warteliste. Fehlt sie, zeigt das Cockpit oben einen
   roten Hinweis.
3. Danach einmal **`/admin/`** öffnen. Beim ersten Aufruf prüft das Admin die
   englischen Texte (vorher automatische Sicherheitskopie unter *Backups*) und zieht
   veraltete Übersetzungen im Hintergrund nach.
4. Kurz prüfen: *Postfach → Einstellungen → „Verbindung testen“*.

### Hinweise zum Website-Update v7 (neues Design, Version 56)

- **Mit hochladen** (wie immer alles außer `data/` und `media/`), besonders wichtig:
  die neue Datei **`assets/tailwind.css`** und die geänderte **`.htaccess`** im
  Hauptordner. Ohne `assets/tailwind.css` fehlen einzelne Abstände/Farben, weil die
  Website das frühere Tailwind-Programm aus dem Internet nicht mehr lädt (dadurch
  baut sich jede Seite schneller und ohne kurzes Flackern auf).
- **Schnellere Bilder (WebP):** Ab jetzt legt das Admin zu jedem hochgeladenen
  JPG/PNG automatisch eine kleinere WebP-Version daneben (`foto.jpg.webp`). Die
  `.htaccess` liefert sie an alle Browser aus, die WebP können – Adresse und
  Aussehen bleiben gleich, die Datei ist oft 70–95 % kleiner. **Einmalig** nach dem
  Update im Admin unter **Medien** auf **„⚡ Jetzt für … ältere Bilder erstellen“**
  klicken (bei vielen großen Bildern ggf. mehrmals, es läuft in Etappen).
  Die WebP-Kopien erscheinen nicht in der Medien-Liste; löschst du ein Bild,
  verschwindet seine Kopie mit.
- Ersetzt du ein Bild einmal **per FTP** unter gleichem Namen, danach im Admin unter
  *Medien* wieder auf „Jetzt erstellen“ klicken – bis dahin bekommen Browser die
  ältere WebP-Version.
- **Wo stelle ich was ein? (seit Version 57)**
  - Knöpfe und Video im Spiele-Durchlauf der Startseite: *Spiele → Spiel → Darstellung → „Durchlauf: Video & Knöpfe“*.
  - Knöpfe im Kopfbereich einer Spielseite: *Spiele → Spiel → Seiten-Aufbau → Hero-Block*.
  - Knopf oben rechts: *Studio & Startseite → „Knopf oben rechts (Kopfzeile)“*. Fehlt das gewählte Ziel noch
    (z. B. kein Wishlist-Link eingetragen), zeigt er so lange den Standard-Knopf – danach stellt er sich von selbst um.
  - Bilder bei „Über uns“: *Studio & Startseite → Über uns* (drei feste Plätze, mit 🎯 Fokus den Bildausschnitt wählen).
  - Press Kit: eigener Menüpunkt *Spielbetrieb → Press Kit*.
  - Die Spielseite zeigt die Seiten-Blöcke genau in der Reihenfolge, in der sie im Admin stehen.
- Die Bauanleitung für `assets/tailwind.css` liegt außerhalb des Upload-Ordners in
  `design/website-redesign/tailwind/` (nur nötig, wenn neue Tailwind-Klassen
  dazukommen).

### FRONTLINERS – Nachrichten & Challenges direkt ins Spiel (neu)

Im Admin unter **Spielbetrieb → FRONTLINERS** (nur für Inhaber):

- **Posteingang:** Nachrichten mit Geschenken (Geld, XP, Tarnmuster, Titel,
  Visitenkarte, Uniform, Fahrzeug-Tarnung, Waffe, Aufsatz) an alle, neue,
  erfahrene, zurückkehrende oder bestimmte Spieler (Steam-IDs) – Englisch und
  Deutsch, mit Start/Ende und Vorschau. *Veröffentlichen*, *Als Entwurf speichern*,
  *Duplizieren*, *Zurückziehen*. Die Knöpfe „Englisch aus Deutsch“ / „Deutsch aus
  Englisch“ füllen die andere Sprache maschinell vor (bitte kurz prüfen).
- **Challenges:** eingebaute Tages-, Wochen- und Season-Challenges ändern,
  abschalten oder zurücksetzen; eigene anlegen. Vor dem Veröffentlichen wird alles
  nach den Regeln des Spiels geprüft (Fehler und Warnungen erscheinen über dem
  Formular).
- **Events** (vierter Reiter bei den Challenges, ab Spielversion 0.7.3): eine
  Reihe Challenges mit gemeinsamem Namen (Englisch/Deutsch, höchstens 40 Zeichen)
  und festem Zeitraum – im Spiel im Reiter EVENTS mit „ENDS IN …“, alle geschafft =
  5.000 XP Bonus. Ablauf: *Neues Event* (Name, Start, Ende) → *Challenge
  hinzufügen* → *Event veröffentlichen* (mit allen seinen Challenges). Name und
  Zeitraum stehen nur am Event und werden beim Veröffentlichen in jede seiner
  Challenges geschrieben; Ids nach dem Muster `web-e-JJJJMMTT-kurzname`. Events
  zählen zu den höchstens 60 Einträgen. Warnungen bei zeitlich überlappenden
  Events (sie teilen sich im Spiel die Zähler – am besten nur ein Event zur Zeit)
  und bei fehlendem deutschen Namen. Ein **laufendes** Event umzubenennen startet
  es für alle Spieler neu (Fortschritt bei 0) – das geht nur mit Häkchen.
  *Zurückziehen* nimmt das Event mit allen Challenges aus dem Spiel; wieder
  veröffentlicht, kommen sie mit. Im Spiel eingebaute Events (aus dem Katalog)
  lassen sich ändern, einzelne Challenges abschalten, und alles lässt sich
  zurücksetzen.
- **Season:** Name (EN/DE) ändern ohne Fortschrittsverlust; *Neue Season starten*
  setzt den Season-Fortschritt **aller Spieler** zurück (mit Bestätigung).
- **Katalog & Schnittstelle:** Nach jedem Spiel-Update die `catalog.json` aus dem
  FRONTLINERS-Dashboard (Seite *INBOX* → *EXPORT FOR THE WEBSITE*) hier hochladen –
  sie liefert die Auswahllisten. Bis dahin gilt der mitgelieferte Katalog (0.7.3).
- Das Spiel holt `https://planigames.com/frontliners/news.json` und
  `…/challenges.json` beim Start und alle 10 Minuten. Die Dateien liegen sicher in
  `data/` (werden beim Hochladen nie überschrieben, sind im Backup) und werden über
  `frontliners/feed.php` ausgeliefert.
- **Hochladen:** den neuen Ordner **`frontliners/`** mit hochladen – inklusive der
  versteckten Datei **`frontliners/.htaccess`** (im FTP-Programm „versteckte Dateien
  anzeigen“). Danach im Admin unter *Katalog & Schnittstelle* auf „Ansehen“ klicken:
  Vor dem ersten Veröffentlichen kommt „not published yet“, danach die Datei.
- Erst das **nächste Spiel-Update** liest Challenges und deutsche Texte von der
  Website. Ab dann braucht es für Nachrichten und Challenges kein Update mehr.

---

## Der „Website-Builder" für Game-Seiten

Jede Game-Seite (`game.php?slug=…`) besteht aus **Blöcken**, die du im
Dashboard frei hinzufügst, sortierst und füllst:

**Hero**, **Textabschnitt**, **Feature-Kacheln**, **Bildergalerie**,
**Trailer/Video** (YouTube-Link oder Datei), **Zitate/Reviews**,
**Kennzahlen**, **Roadmap** (Zeitstrahl), **Call-to-Action**, **Abstand**.

Jedes Spiel hat eine eigene **Akzentfarbe** — so bekommt jede Game-Welt
ihren eigenen Look, während der Studio-Rahmen edel schwarz bleibt.

**Spiele-Verwaltung im Dashboard:** links die Spieleliste (Suche, Filter,
Reihenfolge per Ziehen), rechts genau ein Spiel mit den Reitern *Übersicht ·
Seiten-Aufbau · Darstellung · Community · Einstellungen*. Gespeichert wird immer
nur das geöffnete Spiel. Blöcke lassen sich **ausblenden statt löschen**.

- **Web-Adresse (Slug) ändern** nur über *Einstellungen → Ändern…*: Warteliste,
  Vorschläge, Board, Devlog-Zuordnung, Statistik und die englische Fassung ziehen
  automatisch mit um; vorher entsteht eine Sicherheitskopie (Backups → „Vor
  Adress-Umzug“), und die alte Adresse leitet dauerhaft weiter (`data/redirects.json`).
- **Logo platzieren** (*Darstellung*): zeigt die echte Spielseite in Laptop-,
  Full-HD-, 1440p- und Handy-Größe; eine Ampel meldet, ob das Logo Badge, Text,
  Buttons oder das Menü überdeckt. Durchsichtiger Rand in der Logo-Datei wird
  automatisch ignoriert – das Logo steht bei „Links“ exakt bündig am Text, ohne
  Lücken darüber oder darunter. Der **Abstand** zwischen Status-Badge, Logo und
  Text ist einstellbar (Standard 20 px, am Handy etwas kleiner).

---

## Mehrsprachigkeit (Deutsch / Englisch) – Deutsch ist die Vorlage

Die Website hat einen **Sprachumschalter (DE/EN)** oben rechts. Gepflegt wird
immer **auf Deutsch** – Englisch folgt automatisch:

1. Du änderst einen deutschen Text und speicherst.
2. Die englische Übersetzung dieses Textes gilt ab sofort als **veraltet** – die
   Website zeigt englischen Besuchern **so lange den aktuellen deutschen Text**,
   bis das Englische nachgezogen ist (nie eine alte, falsche Übersetzung).
3. Ist **„Automatisch nachziehen“** an (Standard), übersetzt das Admin die
   geänderten Texte im Hintergrund neu (unten links erscheint kurz „Englisch wird
   nachgezogen …“). Kostenloser Dienst *MyMemory*, **kein API-Key nötig**.

**Englisch ansehen/anpassen:** in jedem Bereich oben auf **EN** umschalten. Die
Ansicht ist überall gleich: links das deutsche Original, rechts das Englische, je
Text ein Status – *aktuell*, *veraltet*, *fehlt* (selten *ungeprüft*).
- **Neu übersetzen** (je Text) · **✓ Passt** (Übersetzung bleibt, gilt als aktuell)
- **Veraltete & fehlende übersetzen** · **Alles neu aus dem Deutschen übersetzen**
  (legt vorher eine Sicherheitskopie an) · **Alle als geprüft markieren**

Gut zu wissen:
- Englische Texte liegen in `data/*.en.json`; jeder merkt sich unter `_src` einen
  Fingerabdruck des deutschen Textes, aus dem er übersetzt wurde.
- Beim ersten Aufruf des neuen Admins werden alte Übersetzungen einmalig geprüft
  (vorher Sicherheitskopie unter *Backups*): Texte, die offensichtlich nicht mehr
  zum Deutschen passen (z. B. alter Spielname „WARCATS“, andere Zahlen, fehlende
  Absätze), werden als veraltet markiert und neu übersetzt.
- **Gleich in allen Sprachen:** Spielname, Studio-Name, Personennamen, E-Mail-
  Adressen, Links, Bilder, Farben, Zahlen/Jahreszahlen und der Seitenaufbau.
- **Übersetzungsdienst (MyMemory, kostenlos):** Der Admin bündelt Zeilen zu wenigen
  Anfragen, wartet kurz, wenn der Dienst bremst, und merkt sich schon übersetzte
  Absätze (`data/i18n-cache.json`) – nach einer Änderung wird nur der geänderte
  Absatz neu übersetzt. Bremst der Dienst dauerhaft oder ist das Tageskontingent
  aufgebraucht, macht das automatische Nachziehen **still** Pause (5 Min. bis
  6 Std., beim Kontingent bis zur genannten Uhrzeit) – ohne Hinweis bei jedem
  Seitenaufruf. Grund und Uhrzeit stehen in der Übersetzungs-Ansicht; mit
  „Veraltete & fehlende übersetzen“ lässt es sich jederzeit selbst anstoßen.
  Bis dahin zeigt die Website den deutschen Text.
- Lässt sich ein einzelner Text nicht automatisch übersetzen, wird er 24 Std.
  übersprungen und in der Übersetzungs-Ansicht (und im Cockpit) als „bitte von
  Hand“ markiert.

---

## Mails, Keys & Warteliste

- **Postfach – Kopie (Cc/Bcc):** Beim Verfassen und Antworten blendet der Knopf
  **„Cc/Bcc“** neben „An“ zwei Felder ein. Mehrere Adressen mit Komma (oder
  Semikolon) trennen; auch „Name <adresse>“ wie aus Outlook kopiert geht. Cc sehen
  alle Empfänger, Bcc (Blindkopie) niemand. Lehnt der Mailserver eine Adresse ab,
  geht die Mail an niemanden raus und das Postfach sagt, welche Adresse es war.
  Unter „Gesendet“ stehen Cc und Bcc mit dabei.
- **Allen antworten:** Ging eine Mail an mehrere Leute (oder mit Cc), zeigt der
  Lesebereich alle Empfänger und den Knopf **„Allen antworten“** – der Absender
  kommt in „An“, alle anderen in „Cc“ (die eigenen Adressen nicht).
- **Signatur bei Antworten:** Die Signatur steht direkt unter der neuen Antwort,
  darunter erst der Verlauf („Am … schrieb …:“) – auch beim Weiterleiten und bei
  Antworten auf Kontakt-Anfragen.
- **Papierkorb:** Im Lesebereich **„Papierkorb“**, oder links in der Liste
  Häkchen setzen (am Handy erst oben auf ✓ „Mehrere auswählen“) und **„In den
  Papierkorb“**. Direkt danach geht **„Rückgängig“**; unter *Postfach →
  Papierkorb* holt **„Wiederherstellen“** Nachrichten zurück in den Posteingang.
  Es ist der Papierkorb-Ordner des Mailservers (derselbe wie im Webmailer und auf
  dem Handy) – das Dashboard löscht nie endgültig. Gibt es noch keinen
  Papierkorb-Ordner, legt das Dashboard „Trash“ an.
- **Spiel-Karte in Mails:** Im Mail-Editor (Postfach, Newsletter, Warteliste)
  fügt der Button **„Spiel“** eine Karte mit Cover, Kurztext und großem
  Wishlist-Button ein. Der Button führt zum Link aus *Spiele → [Spiel] →
  Einstellungen → „Wishlist / Store-Link“* (bei Steam-Links heißt er „Jetzt auf
  Steam wunschlisten“). Ohne Link führt er zur Spielseite („Zum Spiel“).
- **Keys pro Spiel** (*Spielbetrieb → Keys & Presse*): Keys je Spiel einfügen (einer pro
  Zeile – doppelte werden übersprungen), an Presse/Streamer vergeben, als
  eingelöst markieren oder zurücksetzen, als CSV exportieren.
- **Warteliste anschreiben** (*Community → Beta-Warteliste → „Warteliste
  anschreiben“*): an alle, nur an noch nicht Angeschriebene oder an die ersten N
  der Rangliste. Platzhalter `{platz}`, `{spiel}` und – wenn Keys verteilt
  werden – `{key}`. Optional die Spiel-Karte, ein persönlicher Key pro Empfänger
  (wird unter *Keys* automatisch als vergeben markiert) und der Button **„Weiter
  informiert bleiben?“** – wer klickt, landet bestätigt im Newsletter. Jede Mail
  geht einzeln raus (niemand sieht andere Adressen) und enthält einen
  Abmelde-Link. Erst „Testmail an mich“, dann senden; ein unterbrochener Versand
  lässt sich fortsetzen.
- **Zum Rechtlichen (keine Rechtsberatung):** Wer auf der Beta-Warteliste steht,
  wartet auf Beta-Infos – Mails zu Beta-Zugang, Keys und Terminen passen dazu.
  Reine Werbung ohne Einwilligung ist in Deutschland heikel; dafür den
  Einwilligungs-Button nutzen und Werbung danach über den Newsletter schicken.

---

## Gut zu wissen

- **Design / Schriften:** Die Seite lädt Tailwind & Fonts per CDN beim
  Besucher — funktioniert auf All-Inkl ohne weiteres Setup.
- **Bilder/Videos:** Web-optimiert hochladen (komprimierte PNG/JPG, MP4/
  WebM). Sehr große Trailer besser über YouTube einbinden (Block „Trailer").
  Maximale Upload-Größe richtet sich nach der PHP-Einstellung
  `upload_max_filesize` (in KAS unter PHP-Einstellungen anpassbar).
- **Eigenes Logo:** Unter **Studio → Logo** ein transparentes PNG/SVG
  hochladen — ersetzt automatisch den Schriftzug in Kopf- und Fußzeile.
- **Sicherheit:** `/admin/` ist passwortgeschützt (Session + CSRF). Für
  zusätzlichen Schutz kannst du in KAS unter **Tools → Verzeichnisschutz**
  den Ordner `admin/` zusätzlich mit HTTP-Auth absichern.
- **Newsletter:** Das Anmeldeformular läuft über `subscribe.php` direkt auf
  All-Inkl. Anmeldungen landen in `data/subscribers.json` und sind im
  Dashboard unter **Newsletter-Abos** einseh-/exportierbar.
- **SEO:** `sitemap.php` (erreichbar als `/sitemap.xml`) und `robots.txt`
  sind dabei; Game-/Devlog-Seiten (`game.php`/`devlog.php`) liefern korrekte
  Titel & Social-Vorschaubilder. Standard-Vorschaubild: `media/og.jpg`.
- **Backups:** Deine Inhalte stecken komplett in `data/*.json` — einfach
  per FTP herunterladen = fertiges Backup.
- **Postfach:** Verfassen mit Formatierung (fett, kursiv, Listen, Zitat, Link),
  Anhänge senden (zusammen bis 10 MB) und empfangen/herunterladen, Weiterleiten
  inkl. Anhängen, mehrere Signaturen (Studio + pro Person, Standard je Admin).
  Jede Mail geht mit Text- und HTML-Fassung raus (besser für Spamfilter).
- **Mehrere Postfächer:** Neben dem Hauptpostfach (z. B. `hello@…`) verbindet
  der Owner unter *Postfach → Einstellungen → Persönliche Postfächer* weitere
  Adressen (z. B. `dominic@…`): Adresse und Passwort aus dem KAS eintragen und
  ankreuzen, wer das Postfach sehen darf. Wer mehrere Postfächer sieht, schaltet
  oben im Postfach um; Cockpit und Glocke zählen alle eigenen Postfächer zusammen.
  Mails aus einem persönlichen Postfach gehen immer von dessen Adresse raus –
  mit der passenden Signatur (gleiche Adresse bzw. Name der Person; im
  Postfach-Dialog auch fest einstellbar). Newsletter und Warteliste gehen immer
  über das Hauptpostfach. „Verbindung testen“
  prüft die Zugangsdaten, ohne etwas zu senden. Die Mails selbst bleiben auf dem
  Mailserver – „Entfernen“ trennt nur die Verbindung zum Dashboard.
- **Datenschutz der Daten:** In `data/` sind per Web nur `studio`, `team`,
  `games`, `patchnotes`, `legal` (+ `.en`) und `redirects.json` abrufbar – alles
  andere sperrt die Root-`.htaccess` (zweite Sperre: `data/.htaccess`). Das
  Cockpit prüft das regelmäßig selbst und warnt, falls etwas offen liegt.

## Lokal testen (optional)

Im Ordner `planigames/` einen lokalen PHP-Server starten:

```
php -S localhost:8080
```

Dann `http://localhost:8080` (Website) bzw. `http://localhost:8080/admin/`
(Dashboard). So funktionieren sowohl die JSON-Inhalte als auch das Admin
wie auf dem echten Server.
