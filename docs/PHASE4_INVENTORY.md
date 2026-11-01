# Phase 4 — Lager und Einkauf

Stand: 7. Oktober 2026. Lokal implementierter Umfang auf Basis der Phase-4-Fachplanung in `CLASS_DIAGRAM_ALL_PHASES.md`.

## Funktionsumfang

- Lager, Lieferanten mit Kontaktdaten, Kategorien und strukturierte Mengeneinheiten; anlegen, ändern, deaktivieren.
- Bestehende Katalogprodukte einer Lagereinheit und optional einer Kategorie zuordnen. Dienstleistungen sind ausgeschlossen.
- Mehrere Barcode-/QR-Kennungen je Produkt; eindeutige Kennungen je Mandant und Suche nach eingescanntem Kennungswert. Ein Tastaturscanner kann das Suchfeld bedienen. Kameraerkennung und Etikettendruck sind nicht Bestandteil dieses Umfangs.
- Mindestbestand je Produkt, angewendet auf jedes aktive Lager. Die Bestandsübersicht zeigt auch konfigurierte Produkte ohne bisherigen Zugang mit Bestand null; Filter für Unterschreitung, Lager und Produkt.
- Anfangsbestand, Zu- und Abgänge über begründete Bestandskorrekturen. Positive und negative Mengen sind möglich, negative Endbestände nicht.
- Atomare Umlagerungen mit Aus- und Zugang im selben Vorgang.
- Inventur ausgewählter Produkte mit absoluten Zählmengen. Nicht ausgewählte Produkte bleiben unverändert. Ein zwischen Speicherung und Buchung veränderter Bestand führt zu HTTP 409; die veraltete Inventur muss storniert und neu erfasst werden.
- Bestellanforderung → Einreichung → Freigabe/Ablehnung → Bestellung. Die Übernahme erhält die freigegebenen Produkte und Mengen; Preise, Rabatte, Steuer und Lieferant werden bei der Übernahme ergänzt.
- Direkte Bestellungen, serverseitige Dezimalberechnung und Lieferantensnapshot. Bestätigung einer Bestellung löst keine Nachricht und keinen externen Einkauf aus.
- Teilwareneingänge gegen offene Bestellpositionen; Restmengenprüfung beim Anlegen **und** beim Buchen. Nur gebuchte Eingänge erhöhen den Bestand.
- Nachvollziehbares, unveränderliches Bewegungsjournal mit Beleg, Zeitpunkt, Änderungsmenge und Folgebestand. Belegaktionen und Stammdatenänderungen erscheinen zusätzlich im bestehenden Audit Log.
- Oberfläche unter `/inventory`, Navigation und Dashboard-Zugang, Englisch/Arabisch mit RTL und paginierten Listen.

## Belegmodell und Zustände

Die im Fachdiagramm getrennt dargestellten Belegarten verwenden gemeinsame Tabellen `inventory_documents` und `inventory_lines`. `kind` trennt Bestellanforderung, Bestellung, Wareneingang, Inventur, Umlagerung und Korrektur. Lager, Lieferanten, Kategorien, Einheiten, Kennungen, Bestände und Bewegungen haben eigene Tabellen und Modelle. Produkt- und Quellenreferenzen der Positionen besitzen Fremdschlüssel.

| Belegart | Ablauf |
|---|---|
| Korrektur / Inventur / Umlagerung / Wareneingang | `draft → posted` oder `draft → cancelled` |
| Bestellanforderung | `draft → submitted → approved → converted`; alternativ Ablehnung oder zulässige Stornierung |
| Bestellung | `draft → ordered → partially_received → received`; Stornierung vor dem ersten gebuchten Wareneingang |

Entwürfe verändern keinen Bestand. Belege werden nicht gelöscht oder nachträglich umgeschrieben. Fehlerhafte Entwürfe werden storniert und ersetzt. Korrekturen bereits gebuchter Bestände erfolgen durch einen neuen Korrekturbeleg mit Begründung. Eine automatische Rückabwicklung von Wareneingängen oder Lieferantenretouren ist nicht enthalten.

Nummern: `ADJ`, `CNT`, `TRF`, `REQ`, `PO`, `GRN`, jeweils mit Erstellungsjahr und fortlaufender mandantenbezogener Nummer. Stornierungen geben Nummern nicht frei.

## Integrität und Berechtigungen

- Alle Endpunkte liegen hinter Mandantenauflösung, aktiviertem Modul `inventory` und `inventory.view`.
- `inventory.manage`: Lagerstammdaten, Produktkonfiguration, Korrekturen, Inventuren und Umlagerungen.
- `purchasing.manage`: Bestellanforderungen, Bestellungen und Wareneingänge.
- Freigabe/Ablehnung einer Anforderung benötigt zusätzlich `purchasing.approve`.
- Die Firmeninhaberrolle erhält die Rechte durch erneutes Ausführen von `AuthorizationSeeder`. Andere Rollen benötigen eine explizite Zuweisung.
- Alle Inventarschreibvorgänge sperren zuerst den Mandantendatensatz in einer Transaktion. Dadurch werden erstmalige Bestandsanlage, Nummernvergabe, Transfers, Inventuren und konkurrierende Eingänge pro Mandant serialisiert. Diese bewusst einfache Sperrstrategie ist für das lokale MVP ausgelegt.
- Anlage verlangt einen UUID-Idempotenzschlüssel. Wiederholung desselben Inhalts liefert denselben Beleg; abweichender Inhalt unter demselben Schlüssel führt zu HTTP 409. Übergänge benötigen `version`; bereits ausgeführte identische Übergänge sind wiederholbar.
- Mengen und Bestände verwenden vier Nachkommastellen und serverseitig `BigDecimal`. Bestellbeträge werden pro Position in der Währungspräzision gerundet; Rabatt vor Steuer.
- Eine benutzte Lagereinheit kann nicht ausgetauscht werden. Katalogänderungen dürfen konfigurierte Lagerprodukte nicht in Dienstleistungen umwandeln. Produkte und Lager mit Restbestand können nicht deaktiviert werden. Historisch referenzierte Produkte werden nicht gelöscht.

## API

Basis: `/api/v1/inventory`. Listen liefern `data` und `meta` mit Seitennavigation.

| Methode | Pfad | Funktion |
|---|---|---|
| GET / POST | `/warehouses`, `/suppliers`, `/categories`, `/units` | Stammdaten lesen / anlegen |
| PUT | `/{resource}/{id}` | Stammdaten ändern / deaktivieren |
| GET | `/products?search=...` | Katalogprodukte einschließlich Lagerprofil und Kennungen |
| PUT | `/products/{id}` | Lagereinheit, Kategorie, Mindestmenge, Kennungen |
| GET | `/balances?warehouse_id=...&low_stock=1&search=...` | Bestand und Mindestbestand |
| GET | `/movements?warehouse_id=...&catalog_item_id=...` | Bewegungsjournal |
| GET / POST | `/documents` | Belege auflisten / Entwurf anlegen |
| GET | `/documents/{id}` | Beleg und Positionen |
| POST | `/documents/{id}/status` | `{ "status": "posted", "version": 1 }` |
| POST | `/documents/{id}/convert` | Freigegebene Anforderung als Bestellung übernehmen |

Dokumentfilter: `kind`, `status`, `search` (Nummer), `page`. Stammdaten, Produkte, Bestände und Bewegungen unterstützen `per_page` bis 100.

Beispiel Bestellung:

```json
{
  "kind": "order",
  "idempotency_key": "CLIENT-GENERATED-UUID",
  "supplier_id": "SUPPLIER-PUBLIC-UUID",
  "currency_code": "EUR",
  "document_date": "2026-10-07",
  "notes": "Local demo order",
  "lines": [{
    "catalog_item_id": "PRODUCT-PUBLIC-UUID",
    "quantity": "10",
    "unit_price": "20",
    "discount_percent": "0",
    "tax_percent": "19"
  }]
}
```

Ergebnis: 238,00 EUR. Ein Wareneingang verwendet `kind: receipt`, die Bestell-UUID in `source_id`, ein `warehouse_id`, einen neuen Schlüssel und ausgewählte Positionen mit den tatsächlich eingegangenen Mengen. Umlagerungen verwenden `warehouse_id` und `destination_id`.

## Bestehende Installation aktualisieren

Vor Änderungen an einer echten Arbeitsdatenbank den üblichen Sicherungs- und Releaseprozess verwenden. Die Migration ist additiv; vorhandene Phase-1–3-Tabellen und Daten bleiben bestehen.

```powershell
cd backend
php artisan migrate
php artisan db:seed --class=AuthorizationSeeder
php artisan optimize:clear
cd ../frontend
npm run build
```

Anschließend das Modul **Inventory** aktivieren und Benutzerrechte zuweisen. Für jedes Lagerprodukt eine strukturierte Einheit konfigurieren, bevor Belege angelegt werden.

Die vorhandene lokale Demo nutzt `--env=preview`. Optional stellt `php artisan db:seed --class=Phase4DemoSeeder --env=preview` zwei Demo-Lager, einen Lieferanten und ein Produkt bereit. Dieser Seeder ist auf `business_saas_preview` und den Mandanten `demo` begrenzt; er verändert keine Bestände und ist wiederholbar.

## Abgrenzung zu späteren Phasen

Keine Finanzbuchhaltung oder Lagerbewertung, Lieferantenrechnungen, Wechselkurs- oder Einheitenumrechnung, Chargen/Seriennummern, Reservierungen, automatische Verkaufsabbuchung, Lieferantenanbindung oder öffentliches Deployment. Warenabgänge können über begründete Korrekturbelege erfasst werden. Phase 5 ergänzt die Finanzprozesse; ein Produktivbetrieb benötigt weiterhin einen eigenen Release- und Betriebsnachweis.
