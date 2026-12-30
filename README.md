# Dolibarr FinTS Bank Module

**Version 2.5.1** | Automatischer Kontoabruf per FinTS/HBCI

[![Dolibarr](https://img.shields.io/badge/Dolibarr-18.0%2B-blue.svg)](https://www.dolibarr.org)
[![License](https://img.shields.io/badge/license-GPL--3.0-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.0%2B-purple.svg)](https://www.php.net)

> ⚠️ **Hinweis:** Die Installation und Nutzung dieses Moduls erfolgt auf eigene Verantwortung. Es wird empfohlen, vor der Installation ein Backup der Datenbank und des Dolibarr-Verzeichnisses zu erstellen.

> ℹ️ **TAN-Verfahren:** Dieses Modul unterstützt **photoTAN** (TAN eingeben) und die **Freigabe in der Banking-App** (z. B. DKB-App: Vorgang in der App bestätigen, der Abruf geht danach von selbst weiter). chipTAN mit TAN-Generator wird nicht unterstützt.

---

## Features

### Kontoabruf per FinTS
- **Automatischer Abruf** - Kontoauszuege direkt von der Bank abrufen
- **TAN-Unterstuetzung** - photoTAN und Freigabe in der Banking-App (z. B. DKB-App)
- **Mehrere Konten** - Beliebig viele Bankverbindungen verwalten
- **Korrekte Vorzeichen** - Einnahmen positiv, Ausgaben negativ

### Unterstuetzte Banken
- Commerzbank
- Sparkassen
- Volksbanken/Raiffeisenbanken
- Postbank
- DKB
- ING
- Und viele weitere FinTS-faehige Banken

### Transaktionsverwaltung
- **Status-Tracking** - Neu, Importiert, Ignoriert
- **Massen-Import** - Alle neuen Transaktionen auf einmal importieren
- **Ignorieren/Wiederherstellen** - Transaktionen ausblenden und wiederherstellen
- **Bank-Verknuepfung** - Direkter Link zur Dolibarr-Bankbuchung
- **Transaktionen loeschen** - Fuer erneuten Sync

### Rechnungszuordnung
- **Automatische Zuordnung** - Rechnungen anhand Betrag und Referenz finden
- **Manuelle Zuordnung** - Dropdown mit passenden Rechnungen
- **Zahlungserstellung** - Echte Dolibarr-Zahlung wird erstellt
- **Kunden/Lieferanten-Verknuepfung** - Drittpartei wird automatisch zugeordnet
- **Kunden- und Lieferantenrechnungen** - Beide werden unterstuetzt

### Mehrrechnungs-Zuordnung (NEU in v2.3)
- **Manuell zuordnen** - Eine Transaktion auf mehrere Rechnungen aufteilen
- **Freie Suche** - Rechnungssuche ohne Betragsbeschraenkung (nach Nummer oder Kunde/Lieferant)
- **Teilzahlungen** - Nur einen Teilbetrag einer Rechnung zuweisen (z.B. monatliche Raten)
- **Kunden- und Lieferantenrechnungen** - Beide Typen gleichzeitig in einer Aufteilung moeglich
- **Offener Restbetrag** - Anzeige des noch offenen Betrags bei teilweise bezahlten Rechnungen
- **Automatische Zahlung** - Rechnung wird automatisch als bezahlt markiert wenn Gesamtbetrag erreicht

### Auto-Bankabgleich (NEU in v1.2)
- **Automatischer Abgleich** - Importierte Transaktionen werden automatisch als abgeglichen markiert
- **Kein Kontoauszug noetig** - Kein manueller Upload von Bankauszuegen erforderlich
- **Konfigurierbar** - Ein-/Ausschaltbar in den Modul-Einstellungen

---

## Backup-Hinweis

**Vor der Installation oder einem Update:**

```bash
# Dolibarr-Datenbank sichern
mysqldump -u root -p dolibarr > dolibarr_backup_$(date +%Y%m%d).sql

# Dolibarr-Dateien sichern
tar -czvf dolibarr_files_$(date +%Y%m%d).tar.gz /var/www/dolibarr
```

---

## Installation

### Variante A: Über Dolibarr-Modul-Uploader (kein Konsolenzugriff nötig)

Im [Release-Bereich](https://github.com/Gerrett84/dolibarr-fintsbank/releases) das ZIP-Asset der gewünschten Version herunterladen (z.B. `fintsbank-2.3.5.zip`) und über Dolibarr hochladen:

```
Setup -> Module -> Externes Modul hochladen
```

Dieses ZIP enthält die `php-fints`-Bibliothek bereits fertig installiert (`vendor/`), ein separates `composer install` ist **nicht** nötig. Wichtig: Das automatische "Source code (zip)"-Download von GitHub (grüner "Code"-Button) funktioniert **nicht** — das enthält weder `vendor/` noch die von Dolibarr erwartete Ordnerstruktur. Immer das ZIP-Asset aus den Releases nehmen.

### Variante B: Per Git-Checkout (für Entwicklung, Konsolenzugriff erforderlich)

```bash
# 1. Download
cd /var/www/dolibarr/htdocs/custom
git clone https://github.com/Gerrett84/dolibarr-fintsbank.git fintsbank

# 2. php-fints Library installieren
cd fintsbank
composer install

# 3. Berechtigungen
chown -R www-data:www-data /var/www/dolibarr/htdocs/custom/fintsbank

# 4. In Dolibarr aktivieren
# Setup -> Module -> FinTS Bank -> Aktivieren
```

**Voraussetzungen:**
- Dolibarr 18.0+
- PHP 8.0+ mit OpenSSL, cURL, mbstring
- Composer (nur für Variante B)

---

## Konfiguration

### Bankverbindung einrichten

1. **FinTS Bank -> Bankverbindungen -> Neu**
2. Dolibarr-Bankkonto auswaehlen (muss bereits existieren)
3. Bankdaten eingeben:
   - **BLZ** - 8-stellige Bankleitzahl
   - **FinTS-URL** - Server-Adresse der Bank
   - **Benutzername** - Online-Banking Zugangsnummer
   - **IBAN** - Fuer Kontoidentifikation

### FinTS-URLs (Beispiele)

| Bank | FinTS-URL |
|------|-----------|
| Commerzbank | `https://fints.commerzbank.de/fints` |
| Sparkassen | `https://banking-[blz].s-fints-pt-[region].de/fints30` |
| Volksbank | Je nach Institut unterschiedlich |
| Postbank | `https://hbci.postbank.de/banking/hbci` |
| DKB | `https://fints.dkb.de/fints` (BLZ 12030000, Anmeldename und Passwort wie im DKB-Banking) |
| ING | `https://fints.ing.de/fints/` |

---

## Verwendung

### Workflow

```
1. Sync      ->  2. Import      ->  3. Zuordnung
(von Bank)       (ins Bankkonto)    (mit Rechnung)
```

### Kontoabruf

1. **FinTS Bank -> Kontoabruf**
2. Bankkonto auswaehlen
3. PIN eingeben
4. TAN eingeben (photoTAN/pushTAN)
5. Transaktionen werden automatisch geladen

### Transaktionen verwalten

1. **FinTS Bank -> Transaktionen**
2. Neue Transaktionen pruefen
3. **Schritt 1 - Import:**
   - **Importieren** - Einzelne Transaktion ins Bankkonto
   - **Alle importieren** - Alle neuen auf einmal
   - **Ignorieren** - Transaktion ausblenden
4. **Schritt 2 - Zuordnung (nach Import):**
   - **Auto-Match** - Automatisch passende Rechnung finden
   - **Manuell** - Rechnung aus Dropdown waehlen
   - **Alle zuordnen** - Alle importierten automatisch zuordnen

### Rechnungszuordnung

Nach dem Import koennen Transaktionen mit Rechnungen verknuepft werden:

- **Einnahmen** (positive Betraege) -> Kundenrechnungen
- **Ausgaben** (negative Betraege) -> Lieferantenrechnungen

Bei der Zuordnung wird automatisch:
- Eine echte Dolibarr-Zahlung erstellt
- Die Rechnung als bezahlt markiert
- Der Kunde/Lieferant verknuepft
- Die Bankbuchung mit der Zahlung verbunden

---

## Sicherheit

- PINs werden **nicht gespeichert** - Eingabe bei jedem Abruf
- TAN-Verfahren nach Bankvorgabe
- Alle Verbindungen verschluesselt (HTTPS/TLS)
- Session-Daten werden nach Abschluss geloescht

---

## Troubleshooting

**Verbindungsfehler?**
- FinTS-URL korrekt?
- BLZ 8-stellig?
- Benutzername = Online-Banking Zugangsnummer

**TAN-Fehler?**
- Richtiges TAN-Verfahren aktiviert?
- photoTAN-App aktuell?
- Push-Benachrichtigung erhalten?
- Freigabe in der App (z. B. DKB): Die App muss bei der Bank als Freigabe-Gerät eingerichtet sein. Die DKB verlangt bei jedem Abruf zwei Freigaben (Anmeldung und Umsätze).

**Import-Fehler?**
- Dolibarr-Bankkonto mit FinTS-Konto verknuepft?
- Berechtigungen fuer Bankmodul vorhanden?

**Falsche Vorzeichen?**
- Transaktionen loeschen und neu synchronisieren
- Ab v1.1 werden Vorzeichen korrekt erkannt

---

## Changelog

### v2.5.1 (2026-12-30)
**Bitte aktualisieren** – behebt fehlende Umsätze und Sicherheitslücken.
- **Umsätze werden per CAMT abgerufen** (MT940 nur noch, wenn die Bank kein CAMT anbietet). Manche Banken liefern im MT940 nicht alle Buchungen. Bereits gespeicherte Umsätze werden auch nach dem Formatwechsel erkannt; zwei identische Zahlungen an einem Tag bleiben beide erhalten.
- **„Synchronisieren ab“** steht jetzt eine Woche vor dem neuesten gespeicherten Umsatz, damit nachträglich gebuchte Umsätze nicht durchrutschen.
- **Zugeordnete Buchungen werden abgeglichen** (Auszugsnummer `FINTS-` + Buchungsdatum). „Zurücknehmen“ hebt diesen Abgleich wieder auf; von Hand abgeglichene Buchungen bleiben unangetastet.
- Nach der Einzelzuordnung fehlten „Zurücknehmen“ und „Rest zuordnen“; bei Ausgängen führte das Rechnungssymbol zur falschen Rechnung.
- **Sicherheit:** Schreibende Aktionen verlangen jetzt das Recht „Bankkonten synchronisieren“ (vorher genügte Lesen); Aufteilungen mit negativen oder doppelten Beträgen werden abgelehnt; Banktexte werden entschärft; FinTS-Adressen nur noch mit `https://`; Bibliotheks- und Build-Ordner sind per Web gesperrt.

### v2.5.0 (2026-12-28)
- **Freigabe in der Banking-App** - Banken mit App-Freigabe statt TAN-Eingabe (z. B. DKB-App) werden unterstützt: Die Abrufseite zeigt „Bitte in der App bestätigen“, fragt im Takt der Bank nach, ob bestätigt wurde, und setzt den Abruf danach selbst fort. Zusätzlich gibt es den Knopf „Ich habe in der App bestätigt“; „Abbrechen“ verwirft den Abruf auch auf dem Server.
- Verlangt die Bank schon für die Kontenliste eine Freigabe, wird auch das unterstützt (vorher Abbruch mit „not supported yet“).
- Jeder Abruf startet mit einem frischen Dialog; die PIN wird nach jedem Abruf aus der Sitzung gelöscht, auch wenn keine TAN nötig war.
- DKB-Adresse in der Tabelle der FinTS-URLs aktualisiert (`https://fints.dkb.de/fints`).

### v2.4.0 (2026-12-20)
- **Kontoabruf auch bei Banken ohne MT940** (#3, danke an b12f) - Die php-fints-Bibliothek ist auf Version 4.2 aktualisiert. Manche Banken (u. a. Volksbanken) liefern Umsätze nur noch im Format CAMT; der Abruf brach dort mit „The server does not support any HIKAZS versions“ ab. Jetzt weicht er automatisch auf CAMT aus, auch wenn die Bank dabei eine TAN verlangt.
- **Voraussetzung jetzt PHP 8.0** (vorher 7.4), wie von php-fints 4 verlangt.
- Bei Banken mit MT940 (z. B. Commerzbank) ändert sich nichts: bereits importierte Buchungen werden weiter erkannt, ein erneuter Abruf legt keine Dopplungen an.
- Hinweis bei der Umstellung auf CAMT: Buchungen, die früher per MT940 importiert wurden, können ein zweites Mal erscheinen, wenn der Abrufzeitraum weit zurückreicht. Den Abruf deshalb ab dem letzten Abruf starten (Vorgabe).

### v2.3.5 (2026-11-25)
- Fix: Kontoabruf brach mit „Declaration of Psr\Log\NullLogger::log(...) must be compatible with Psr\Log\LoggerInterface::log(...)“ ab, wenn Dolibarr oder ein anderes Modul die Logging-Schnittstelle psr/log bereits in einer anderen Version geladen hatte (#2). Die Psr\Log-Klassen werden jetzt immer aus derselben Kopie geladen.

### v2.3.4 (2026-11-24)
- **Fix: Kontoabruf „Unexpected token '<' … is not valid JSON"** (#1) - Der Abruf antwortet immer mit sauberem JSON; PHP-Warnungen und -Hinweise (z. B. Deprecations der php-fints-Bibliothek unter PHP 8.4) landen im Dolibarr-Log statt in der Antwort
- **Verständliche Fehlermeldung** - Kommt trotzdem keine gültige Antwort vom Server, zeigt die Seite den Anfang der Serverantwort statt eines reinen Parser-Fehlers

### v2.3.3 (2026-11-22)
- **Eine Zahlung auf mehrere Rechnungen** - Im Aufteilen-Fenster bleibt die Trefferliste offen, mehrere Rechnungen werden nacheinander angeklickt (bereits gewählte mit ✓); vorgeschlagen wird jeweils der offene Rechnungsbetrag
- **Restbetrag später zuordnen** - Ist die Zahlung größer als die zugeordnete Rechnung, wird nur der offene Rechnungsbetrag gebucht; die Buchung zeigt „Rest x €" und kann weiteren Rechnungen zugeordnet werden (auch später)
- **Fix: doppelte Zahlungen** - Nach Zuordnen/Aufheben/Import leitet die Seite weiter, Neuladen bucht nichts mehr erneut; der Server lehnt Beträge über dem Rest der Zahlung oder dem offenen Rechnungsbetrag ab
- **„Zuordnung aufheben" macht die Zahlungen rückgängig** - löscht nach Rückfrage die erzeugten Zahlungen und setzt die Rechnungen wieder auf offen, die Bankbuchung bleibt (nicht bei abgeglichenen oder bereits in die Buchhaltung übernommenen Buchungen)

### v2.3.2 (2026-06-11)
- **Sicherheit: Verschlüsselungsschlüssel** - PIN-Verschlüsselung verwendet nun einen zufälligen, in Dolibarr gespeicherten Schlüssel statt eines vorhersehbaren datenbanknamens-basierten Schlüssels
- **Sicherheit: Keine Zugangsdaten in Logs** - Bank-URL, Benutzername und BLZ werden nicht mehr in error_log geschrieben

### v2.3.0 (2026-05-01)
- **Manuell zuordnen** - Transaktion auf mehrere Rechnungen aufteilen (neues Panel mit Live-Suche)
- **Freie Rechnungssuche** - Suche nach Rechnungsnummer oder Kunde/Lieferant ohne Betragsbeschraenkung
- **Teilzahlungen** - Beliebigen Teilbetrag einer Rechnung zuweisen (z.B. Ratenzahlung)
- **Gemischte Zuordnung** - Kunden- und Lieferantenrechnungen in einer Aufteilung kombinierbar
- **Restbetrags-Anzeige** - Noch offener Betrag sichtbar bei bereits teilweise bezahlten Rechnungen
- **Warnung bei Ueberschreitung** - Visueller Hinweis wenn Betrag den Rechnungsrest ueberschreitet
- **DB-Migration** - Neue Tabelle llx_fintsbank_transaction_invoice fuer Mehrfachzuordnungen

### v1.2.2 (2026-03-19)
- **Fix: Menu not visible in Dolibarr v23** – `$conf->fintsbank->enabled` replaced with `isModEnabled("fintsbank")` for compatibility with Dolibarr v23+. Fully backwards compatible with v22 and earlier.

### v1.2.1 (2026-02-23)
- **Menu-Fix** - Admin-Menü erscheint nur noch unter Home > Einstellungen
- Zahnrad-Icon in Modulliste für direkten Zugriff auf Einstellungen

### v1.2.0 (2026-01-28)
- **Auto-Bankabgleich** - Importierte Transaktionen automatisch als abgeglichen markieren
- **Einstellungen-Tab** - Neuer Tab fuer Modul-Einstellungen im Admin-Bereich
- Kein manueller Kontoauszugs-Upload mehr erforderlich

### v1.1.0 (2026-01-06)
- Fix: Commerzbank FinTS-URL korrigiert
- Hinweis: Installation auf eigene Verantwortung
- Hinweis: Nur photoTAN wird unterstuetzt
- Rechnungszuordnung (Kunden- und Lieferantenrechnungen)
- Zahlungserstellung bei Rechnungszuordnung
- Korrekte Vorzeichen (Einnahmen positiv, Ausgaben negativ)

### v1.0.0 (2026-01-01)
- Erster stabiler Release
- FinTS/HBCI Kontoabruf mit photoTAN
- Transaktions-Import ins Dolibarr-Bankkonto
- Massen-Import aller neuen Transaktionen
- Ignorieren/Wiederherstellen von Transaktionen
- Deutsche und englische Sprachunterstuetzung

---

## Release erstellen (für Maintainer)

Release-ZIPs für den Dolibarr-Modul-Uploader werden nicht per GitHubs Auto-Zip erstellt, sondern über `build/build-release.sh`, da es die Composer-Abhängigkeit (`vendor/nemiah/php-fints`) bündelt und den intern erwarteten Ordnernamen (`fintsbank/` statt `dolibarr-fintsbank-<version>/`) setzt:

```bash
./build/build-release.sh v2.3.2
gh release upload v2.3.2 fintsbank-2.3.2.zip -R Gerrett84/dolibarr-fintsbank
```

Details siehe Kommentar am Anfang des Skripts.

---

## Lizenz

GPL v3 oder hoeher

---

## Autor

**Gerrett84** - [GitHub](https://github.com/Gerrett84)

---

**Feedback?** -> [GitHub Issues](https://github.com/Gerrett84/dolibarr-fintsbank/issues)
