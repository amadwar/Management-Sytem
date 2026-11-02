# Plattformverwaltung – Prüfung vom 2. November 2026

## Ergebnis

- Backend: **101 Tests, 809 Assertions erfolgreich** gegen die lokale PostgreSQL-Testdatenbank.
- Oberfläche: **26 Tests in 7 Dateien erfolgreich**.
- Produktionsbuild erfolgreich, initiale Dateien ca. **468 kB**, innerhalb der vorhandenen Größenlimits.
- `git diff --check` ohne Befund; gesamtes Backend besteht die Pint-Formatprüfung, neue Verwaltungsseiten mit Prettier formatiert.
- Neue Migration erfolgreich in der isolierten Vorschau `business_saas_preview` angewendet. Vorhandene Demo bleibt als Altbestand verfügbar.

## Nachgewiesene Regeln

- Firmenzugang und Laufzeitprüfung auch für bestehende angemeldete Benutzer.
- Exaktes exklusives Testende, zukünftiger Beginn und 14–30-Tage-Grenzen.
- Pause/Fortsetzung ohne Fristverlängerung; endgültige Beendigung.
- Ablehnung überlappender Zeiträume und deaktivierter Tarife.
- Unveränderte Leistungen bestehender Zuweisungen nach Tarifänderung.
- Anzeige älterer Abonnementeinträge ohne neue Tarifkopie oder Enddatum.
- Sichere Wiederholung einer Zuweisung nach verlorener Antwort; Konflikte bei geänderten Wiederholungsdaten und veralteten Versionen.
- Modul- und Funktionssperren, Schutz gegen Selbstaktivierung über Moduleinstellungen und Ersteinrichtung, Transaktionsrücknahme bei verweigerter Einrichtung.
- Tatsächliche Benutzer-/Standortanlage verweigert oberhalb der Tariflimits.
- Trennung zwischen Firmen; keine Plattformverwaltung für Firmenbenutzer; keine Betreiberaktionen mit fremden Abonnementkennungen.
- Gesperrte Betreiberkonten verlieren auch mit vorhandener Sitzung ihren Plattformzugang.
- Bestehende CRM-, Verkaufs-, Lager-, Finanz- und Backup-/Restore-Tests weiterhin erfolgreich.

## Browserprüfung

Deutsche Übersicht, Firmenprofil, Tarif-/Testformular, Module und Funktionssuche kontrolliert. Eine CRM-Sperre in der synthetischen Demo über die Oberfläche gespeichert, den Status „Nicht verfügbar“ verifiziert und anschließend die ursprüngliche Freigabe „Tarif übernehmen“ wiederhergestellt. Beide Aktionen sind protokolliert.

Deutsche und englische Funktionssuche mit übersetzten Berechtigungsnamen geprüft. Arabische Mobilansicht und RTL bei 390 px geprüft; keine horizontale Dokumentüberbreite. Desktopanordnung bei 1440 px geprüft. Temporäre Browsergrößen werden nach der Prüfung zurückgesetzt.

Vorschauaufnahme: `output/platform/platform-overview-de.png` (lokales Ergebnis, kein Kundenmaterial).

## Grenzen

Lokale Funktionsprüfung, kein Lasttest und keine unabhängige Sicherheitsprüfung. Hosting wurde wie vereinbart nicht eingerichtet. Abonnementzahlungen, automatische Betreiberrechnungen und E-Mail-Erinnerungen sind nicht integriert; die Oberfläche beschreibt diesen Umfang ausdrücklich. Preise und Verträge müssen vom Betreiber festgelegt werden. Weitere Anforderungen für den öffentlichen Betrieb stehen in `COMMERCIAL_READINESS.md`.

## Erneute Prüfung vor Git-Upload

Alle 101 Backendtests (809 Assertions), 26 Oberflächentests und der Produktionsbuild am 2. November 2026 erneut erfolgreich. Bei der vollständigen Formatprüfung lediglich Zeilenenden und abschließende Leerzeilen in sieben älteren Testdateien bereinigt; danach besteht die gesamte Backend-Formatprüfung. Lokale Konfigurationsdateien, Betreiber-Zugangsdaten, Datenbanken und Backups sind vom Upload ausgeschlossen. Der Katalog und die Plattformvorschau werden als Dokumentationsmaterial mit versioniert.
