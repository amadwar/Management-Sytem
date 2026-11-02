# Plattformverwaltung – lokale Version

Stand: 2. November 2026. Einstieg: <http://127.0.0.1:4200/platform/overview>.
Anmeldung unter `/platform/login` mit dem bereits eingerichteten lokalen Betreiberkonto. Zugangsdaten stehen ausschließlich in der ignorierten lokalen Vorschaukonfiguration; sie gehören nicht in ein Release oder Git.

## Bedienung

1. **Tarife & Testphasen:** Tarif anlegen oder bearbeiten. Name, Beschreibung, Monats-/Jahrespreis, aktive Währung, enthaltene Module, Benutzer-/Standortlimits und 14–30 Standard-Testtage festlegen. Ein leeres Limit bedeutet unbegrenzt. Die Preise sind Verwaltungsangaben; es erfolgen keine automatischen Abbuchungen oder Betreiberrechnungen.
2. **Unternehmen:** Nach Firmenname, Arbeitsbereich oder E-Mail suchen. Neue Firma mit Inhaberkonto anlegen. Neue Firmen erhalten zunächst keinen Zugriff, bis ein Zeitraum zugewiesen wurde.
3. **Zugang & Abonnement:** Aktiven Tarif auswählen. Kostenlose Testphase mit 14–30 Tagen oder vereinbarte Laufzeit mit Beginn und Ende wählen. In der Bestätigung Grund/Notiz erfassen. Zeiten werden in der angezeigten Browserzeitzone eingegeben und gespeichert als UTC verarbeitet.
4. **Zugang sperren/freigeben:** Die Firmensperre übersteuert alle Abonnements und greift auch für angemeldete Benutzer bei der nächsten Anfrage. Das Freigeben der Firma allein verlängert keine abgelaufene Laufzeit.
5. **Module & Funktionen:** Pro Modul zwischen „Tarif übernehmen“, „Freigeben“ und „Sperren“ wählen. Eine zusätzliche Freigabe kann ein Modul außerhalb des Tarifs erlauben; eine Sperre hat Vorrang. Eine abgelaufene Laufzeit oder Firmensperre bleibt wirksam. Weltweit deaktivierte Module bleiben nicht verfügbar.
6. **Einzelne Funktionen:** Die aufgeführten Berechtigungen einzeln sperren oder wieder zulassen. Dies gilt für alle Benutzer der Firma, einschließlich Inhaber. Wiederzulassen erteilt keine neue Benutzerrolle: Die vorhandene Rolle muss die Funktion ebenfalls erlauben. Die Suche berücksichtigt die gewählte Sprache und den Berechtigungscode.
7. **Verlauf:** Abonnementverlauf und Änderungsprotokoll zeigen Zeiträume, Status, vereinbarte Leistungen, Akteur und Gründe. Plattformweite Aktivitäten sind getrennt von den Firmenprotokollen.

## Verbindliche Laufzeitregeln

- Beginn inklusive, Ende exklusive. Am Endzeitpunkt wird der Firmenzugriff automatisch verweigert; dafür ist kein geplanter Hintergrundauftrag nötig.
- Testphasen dauern exakt 14–30 volle Tage ab dem gewählten Beginn. Kein automatischer Wechsel auf einen kostenpflichtigen Tarif.
- Zukünftige Zeiträume sind möglich. Vor dem ersten Beginn besteht kein Zugriff.
- Nicht beendete Zeiträume dürfen sich nicht überschneiden; auch pausierte Zeiträume reservieren ihren Platz.
- Pausieren verlängert den Zeitraum nicht. Fortsetzen ist nur vor Ablauf möglich.
- „Sofort beenden“ ist endgültig. Für eine Verlängerung oder erneute Aktivierung einen neuen Zeitraum zuweisen.
- Planänderungen oder die Deaktivierung eines Tarifs ändern bestehende Zuweisungen nicht. Jede Zuweisung enthält eine feste Kopie ihrer Leistungen, Limits und Referenzpreise. Neue Zuweisungen eines deaktivierten Tarifs werden abgelehnt.
- Alle vorhandenen Benutzer und Standorte zählen für die Limits, einschließlich Inhaber und inaktiver Einträge. Eine Unterschreitung der bestehenden Nutzung löscht keine Daten; neue Einträge sind dann gesperrt.
- Veraltete Bearbeitungsstände werden mit Konflikt abgewiesen. Die Oberfläche lädt aktuelle Daten, ohne eine Änderung automatisch erneut auszuführen. Eine verlorene Antwort auf eine Tarifzuweisung kann mit derselben Anfragekennung sicher wiederholt werden.

## Bestehende Firmen und Aktualisierung

Die Migration `2026_11_02_000000_extend_platform_entitlements` kennzeichnet bestehende Firmen als **Altbestand**. Ihr vorheriger Zugang bleibt bestehen, bis der Betreiber bewusst das erste Abonnement zuweist. Dann ist die Laufzeitkontrolle dauerhaft aktiv. Ein zukünftiger erster Beginn unterbricht den Zugang bis zu diesem Termin; die Oberfläche weist darauf hin. Es gibt keine Kundenfunktion, die Laufzeitkontrolle auszuschalten.

Vor einer Aktualisierung eine zur bisherigen Version passende Sicherung erstellen. Migrationen anwenden, Frontend neu bauen und bereitstellen. Alte Backups benötigen wegen der Schema-Prüfung die passende vorherige Anwendungsversion. Bestehende Finanz-, CRM-, Verkaufs- und Lagerdaten werden durch die Migration nicht verändert.

## Umfang dieser Lieferung

Lokale Betreiberverwaltung mit deutscher, englischer und arabischer Oberfläche, Firmen-/Modul-/Funktionssperren, Tarifen, Testphasen, Zeiträumen, Limits, Historie und Protokollierung. Bestehende Firmen bleiben erhalten. Die bereits vereinbarte spätere Serverbereitstellung sowie automatischer Zahlungseinzug, E-Mail-Erinnerungen und automatische Betreiberabrechnung sind separate Integrationen.

Die allgemeinen Produktions- und Praxistestanforderungen in `COMMERCIAL_READINESS.md` bleiben relevant. Eine funktionierende lokale Verwaltung allein ist keine Freigabe für einen öffentlichen Produktivbetrieb.
