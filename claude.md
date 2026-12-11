# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Projekt

Ein modulares Warenwirtschaftssystem für MeaLana, eine Wollboutique in Österreich.

**Entwickler**: Indranet (Jacky)  
**GitHub**: https://github.com/Kindra2804/mealana-erp

### Lernziel
Jacky ist Anfänger (frisch aus zertifiziertem Kurs).  
Claude ist Trainer – Konzepte erklären, selbst schreiben lassen, Fehler mit Erklärungen korrigieren. **Nicht einfach Code liefern!**

## Stack

- **PHP** 8+, OOP, kein Framework (bewusst!)
- **MariaDB** (XAMPP verwendet MariaDB, nicht MySQL 8 — relevant für CHECK CONSTRAINT Syntax: `DROP CONSTRAINT name` statt `DROP CHECK name`)
- **Vanilla JavaScript** (kein Framework)
- **XAMPP** on Windows (D:\ERP\mealana\ root)
- **VSC** + Git + PowerShell
- **Symlink**: C:\xampp\htdocs\mealana → D:\ERP\mealana\erp\public

## Setup & Development Commands

### Initial Setup
```powershell
# 1. Clone repo
git clone https://github.com/Kindra2804/mealana-erp D:\ERP\mealana

# 2. Copy database config
Copy-Item D:\ERP\mealana\database.example.php -Destination D:\ERP\mealana\erp\config\database.php
# Edit database.php with local credentials

# 3. Create symlink (run as Admin)
New-Item -ItemType SymbolicLink -Path "C:\xampp\htdocs\mealana" -Target "D:\ERP\mealana\erp\public"

# 4. Start XAMPP MySQL + Apache
# Access at: http://localhost/mealana/artikel/liste.php
```

### Database

```powershell
# Neuinstallation: DB mit utf8mb4_general_ci anlegen, dann erp/database/baseline_schema.sql einspielen
# (Version 1.0 = Stand Migration 222 inkl. Stammdaten), danach create_admin.php — siehe docs/installation.md
```

**Ab 1.0 (Baseline-Schnitt 2026-11-04):** `migrations/` ist leer, alle 004–222 stecken in der Baseline. Neue Migrationen beginnen bei **223** (223 = Shop-Wurzelkategorie, nächste **224**). Dev hat die alten Dateinamen weiter in `schema_migrations` (harmlos).

### View & Test

```powershell
# No build step needed!
# Direct file access: C:\xampp\htdocs\mealana
# Browser: http://localhost/mealana/artikel/liste.php
```

## Architecture Overview

### Layered Pattern

```
HTTP Request
    ↓
View (public/*.php)
    ↓
Controller (src/modules/*/Controller.php)
    ↓
Service (src/modules/*/Service.php) ← Business Logic, Validation
    ↓
Repository (src/modules/*/Repository.php) ← Pure DB Access
    ↓
Database (src/core/Database.php) ← PDO Singleton
    ↓
MySQL
```

**Golden Rule**: Each layer only knows the layer directly below it. Views never touch Repository.

### File Organization

```
D:\ERP\mealana\
├── erp/
│   ├── public/              ← Apache DocumentRoot (öffentlich)
│   │   ├── artikel/
│   │   │   ├── liste.php             ← GET /artikel/liste.php
│   │   │   ├── neu.php               ← Form to create
│   │   │   ├── speichern.php         ← POST handler
│   │   │   ├── bearbeiten.php        ← Edit form
│   │   │   ├── aktualisieren.php     ← PATCH handler
│   │   │   ├── detail.php            ← Single article
│   │   │   ├── delete.php            ← Soft delete
│   │   │   ├── variante_neu.php      ← Create variant
│   │   │   ├── variante_speichern.php
│   │   │   ├── variante_bearbeiten.php
│   │   │   └── variante_aktualisieren.php
│   │   ├── lager/
│   │   │   ├── wareneingang.php           ← Goods receipt form
│   │   │   ├── wareneingang_speichern.php ← POST handler
│   │   │   └── variante_suche.php         ← JSON API (barcode scan)
│   │   └── includes/
│   │       └── nav.php (main navigation)
│   │
│   ├── src/
│   │   ├── core/
│   │   │   └── Database.php     ← Singleton PDO instance
│   │   │
│   │   └── modules/
│   │       ├── artikel/
│   │       │   ├── ArtikelRepository.php
│   │       │   ├── ArtikelService.php
│   │       │   └── ArtikelController.php
│   │       ├── lager/
│   │       │   ├── LagerRepository.php
│   │       │   ├── LagerService.php
│   │       │   └── LagerController.php
│   │       ├── lieferanten/
│   │       │   ├── LieferantenRepository.php
│   │       │   └── LieferantenController.php
│   │       └── merkmale/
│   │           ├── MerkmalRepository.php
│   │           └── MerkmalController.php
│   │
│   ├── database/
│   │   ├── schema_current.sql   ← Aktueller Dump (33 Tabellen, Stand 2026-06-11)
│   │   └── migrations/
│   │       ├── 001_hersteller.sql
│   │       ├── 002_steuerklassen.sql
│   │       └── ...
│   │
│   └── config/
│       └── database.php     ← in .gitignore! (never commit)
│
├── docs/
│   ├── anforderungen.md     ← Business requirements
│   └── kontext.md           ← Project context & status
│
├── shop/                    ← Future online shop module
├── .gitignore
├── README.md
├── database.example.php
└── CLAUDE.md               ← This file
```

## Data Model: 33 Tabellen (Stand 2026-06-11)

### Core Domain
```sql
hersteller          → Manufacturers (supplier records)
steuerklassen       → Tax classes (20% normal, 10% reduced for AT)
artikel_typen       → Artikeltypen (code: GARN/NADEL/METERWARE/DOWNLOAD/SET/STANDARD)
                      - hat_varianten, hat_lagerstand, ist_download, ist_set flags
                      - Erweiterbar ohne Schema-Änderung (kein ENUM mehr)
```

### Articles & Variants (Vater/Kind Pattern)
```sql
artikel             → Master article record
                      - artikeltyp_id FK → artikel_typen (kein ENUM mehr)
                      - ist_vater TINYINT(1): Vater-Artikel (hat Achsen/Kinder)
                      - vaterartikel_id INT NULL FK → artikel.id: Kind-Artikel zeigen auf Vater
                      - hat_eigenen_lagerstand TINYINT(1) DEFAULT 1: 0 = bucht auf Vater-Lagerstand
                      - ueberverkauf_erlaubt TINYINT(1): Verkauf auch bei Bestand ≤ 0 (Shop + Kasse)
                      - charge_pflicht TINYINT(1): Chargennummer beim Wareneingang Pflicht
                      - ist_auslaufartikel TINYINT(1): Auslaufend — auto-deaktiviert bei Bestand=0, auto-reaktiviert bei Wareneingang
                      - seriennummer_pflicht TINYINT(1): Seriennummer pro Stück Pflicht [GEPLANT]

-- Artikel-Konstellationen:
-- Typ 1: Standard         — kein vaterartikel_id, keine Achsen
-- Typ 3: Variationsartikel — Achsen/Werte definiert, lagerbestand per Variante (Kind-Artikel)
-- Typ 4a: VarKombi-Kind  — vaterartikel_id gesetzt, hat_eigenen_lagerstand=1
-- Typ 4b: VarKombi-Kind  — vaterartikel_id gesetzt, hat_eigenen_lagerstand=0 (Vater-Pool)

artikel_codes       → GTIN/ISBN/internal codes per article
                      - Kein UNIQUE-Constraint: Duplikat-Erkennung App-seitig
                      - Qualitätslisten: fehlende EAN bei Kind-Artikeln, doppelte EAN systemweit

-- Varianten-System (Achsen/Werte — Migrations 022–027, fertig):
varianten_achsen    → Globale Achsen (Farbe, Stärke, Länge) — darstellungsform VARCHAR(30)
varianten_achse_werte → Werte je Artikel+Achse (Rot, 3mm) — aufpreis, wert_zusatz (z.B. Hex)
artikel_achsen      → Zuweisungen Achse→Artikel, inkl. bedingte Anzeige (bedingungs_achse_id/wert_id)
varianten_kombination_werte → Verknüpft Kind-Artikel mit ihren Achswerten (composite PK)

-- [GEPLANT] seriennummern → Einzelstück-Tracking (analog Chargen)
--   status: lager|reserviert|verkauft|defekt|verloren
--   Anbindung an Kasse/Bestellmodul beim Verkauf
```

### Pricing
```sql
kundengruppen       → Customer segments: Endkunde, Händler, Vertriebspartner
artikel_preise      → Price matrix per (article, customer_group, date_range)
```

### Warehouse & Inventory
```sql
lager               → Warehouses: Ladengeschäft, Messe, Extern, Lager

lagerbestand        → Stock levels per (artikel, warehouse)
                      - UNIQUE(artikel_id, lager_id, charge) — charge kann NULL sein
                      - charge tracking for yarn (Farbkonsistenz critical!)
                      - charge_status: erfasst|unbekannt|nachzutragen

reservierungen      → Überverkauf-Reservierungen (wenn ueberverkauf_erlaubt=1 und Bestand ≤ 0)
                      - kanal VARCHAR(30): 'shop'|'kasse'|'manuell'
                      - referenz_tabelle + referenz_id: polymorphic link (z.B. bestellungen)
                      - status VARCHAR(20): 'offen'|'erledigt'|'storniert'

lager_bewegungen    → Immutable audit log of all movements
                      - Movement type: eingang|ausgang|korrektur|inventur
                      - Always track: bestand_vorher, bestand_nachher
                      - referenz (invoice, order number) for traceability

packplatz_ruecklagerungen → [NEU 2026-07-09] Warteschlange: Ware aus Kassen-Retoure, physisch da aber
                      noch nicht im Lagerbestand — Kasse bucht bei block='retour' nur den finanziellen
                      Ausgleich, packplatz/ruecklagerungen.php macht die tatsächliche Einlagerung
                      (inkl. Chargen-Pflicht-Gate, Zustand neu/gebraucht/beschädigt/defekt)
```

### Attributes & Classification
```sql
merkmal_gruppen     → Attribute groups (e.g. "Fasergehalt", "Maschenbreite")
merkmale            → Individual attributes with data type & unit
artikel_merkmale    → Values assigned to articles
```

### Suppliers
```sql
laender             → ISO-3166 Länder-Referenz (iso_code PK, name_de, ist_eu_mitglied)
lieferanten         → Supplier master data
                      - firma/firmenzusatz (offizieller Name, name bleibt Such-/Kurzbezeichnung)
                      - land FK → laender.iso_code, ustid, steuerregel ENUM(inland/eu_igl/drittland_einfuhr/reverse_charge)
                      - standard_lieferkosten (Vorbelegung Bestellung), iban/bic/bank_name/kontoinhaber
artikel_lieferanten → Supplier-specific SKU, cost (netto_ek), MOQ, lead times
lieferanten_vertreter → Contact persons per supplier (+ anrede)
```

### RKSV / BFR (Kassen-Signatur — Architektur seit 2026-07-06 neu, siehe Memory `project_rksv_bfr`)
```sql
kassen              → + bfr_url, bfr_umsatzzaehler, bfr_aktiv_seit (Stichtag: Belege davor nie signieren)
kassen_bons          → + steuer_a..e, rksv_signatur, rksv_qr, signiert_am (kein bfr_status mehr — Migration 112)
bfr_ausfaelle + bfr_ausfall_ereignisse → Ausfall-Episoden (State-Check-Gate-Modell, ersetzt die alte Nachsignierungs-Warteschlange)
bfr_nullbelege       → Monats-/manuelle Nullbelege, eigener Belegnummernkreis
bfr_kassen_registrierungen → Protokoll/Backup der FinanzOnline-Meldung (nicht die Quelle der Wahrheit — das BFR-Admin-Tool macht die echte Meldung)
bfr_kommunikation_log → [NEU 2026-07-09] Rohdaten-Protokoll jedes /state+/register-Aufrufs (exaktes Request/Response-XML) für Hersteller-Fehlermeldungen
```

### Auth & Permissions (RBAC)
```sql
benutzer            → User accounts
                      - username (UNIQUE), passwort (bcrypt hash), formularname (display name)
                      - aktiv = 0 for soft-disable (never hard delete)
                      - System-User "Jarvis" (id=2, username='system', passwort='!', aktiv=0) für automatische Log-Einträge
                      - max_sessions INT NULL [GEPLANT]: NULL = system default, sonst eigenes Limit

rollen              → Roles: superadmin, admin, mitarbeiter (+ future: kassier, etc.)
berechtigungen      → Permissions in modul.aktion format (e.g. artikel.anlegen, api.zugriff)
                      - 47 permissions across 12 modules defined
rollen_berechtigungen → Pivot: which role has which permission (composite PK)
benutzer_rollen     → Pivot: which user has which role (composite PK, user can have multiple)
```

### Session & Audit
```sql
sessions            → Active login sessions per user
                      - id = PHP session ID (VARCHAR 128, PK)
                      - ip_adresse, user_agent for device tracking
                      - arbeitsplatz_id FK → arbeitsplaetze [GEPLANT]
                      - geraete_token CHAR(36) [GEPLANT]: Kopie für schnellen Lookup
                      - letzte_aktivitaet: auto-updated on activity

-- [GEPLANT] arbeitsplaetze → Geräte-/Platz-Erkennung via UUID-Token (localStorage)
--   name: 'Kasse 1', 'Lager-Scanner', 'Büro' — beim ersten Login vergeben
--   geraete_token: UUID, persistent im Browser-localStorage, NICHT IP-basiert
--   typ: 'kasse','lager','buero','mobil'
--   Grund: IP ändert sich (DHCP/Mobile) → UUID-Token ist gerätegebunden und zuverlässig

-- [GEPLANT] system_einstellungen → Key-Value für globale Limits
--   'max_gleichzeitige_benutzer': systemweites Limit
--   'max_sessions_pro_benutzer': default, überschreibbar per benutzer.max_sessions
--   'auto_logout_andere_session': Bool — älteste Session killen wenn Limit überschritten

aktivitaeten        → Immutable activity log (Logbuch)
                      - benutzer_id FK RESTRICT (log survives user deactivation)
                      - aktion: modul.aktion format (e.g. 'artikel.anlegen')
                      - referenz_tabelle + referenz_id: polymorphic link to any record
                      - details JSON: old/new values, context
```

### Permission Matrix (Roles → Modules)
| Modul | superadmin | admin | mitarbeiter |
|---|---|---|---|
| artikel/varianten | voll | voll | nur anzeigen |
| lager/wareneingang/bestand | voll | voll | buchen + korrigieren |
| inventur | voll | voll | nur anzeigen |
| lieferanten | voll | voll | nur anzeigen |
| benutzer | voll | anlegen+bearbeiten | — |
| api.zugriff | ✓ | — | — |
| shopabgleich | ✓ | — | — |
| berichte | voll | voll | anzeigen+drucken |
| packplatz/kasse | ✓ | ✓ | ✓ |

## Code Patterns & Conventions

### Naming

```php
// Classes: PascalCase
class ArtikelService { }
class LagerRepository { }

// Methods: camelCase
public function findAll(): array { }
public function upsertBestand(array $data): bool { }

// Variables: camelCase
$artikelId = 5;
$bruttoVk = 19.99;

// DB columns: snake_case
artikel_id, farbe_name, brutto_vk

// Foreign key constraints: fk_{table_abbrev}_{column}
fk_artvar_artikel_id
fk_artlief_artikel_id
```

### Request Flow: Example – Create Article

#### 1. View (Form)
```
erp/public/artikel/neu.php
- Session['fehler'], Session['formdata'] for form repopulation on validation error
- old() helper to restore values in input fields
- selected() helper for dropdowns
- Inline JS for conditional fields (Grundpreis only for GARN/METERWARE)
- JS for brutto/netto price calculation based on selected tax class
```

#### 2. Handler (POST endpoint)
```php
// erp/public/artikel/speichern.php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect;

// Filter $_POST to allowed fields only
$artikelData = array_intersect_key($_POST, array_flip([...]));

// Convert empty strings to NULL before service
foreach ($artikelData as &$val) if ($val === '') $val = null;

$service = new ArtikelService();
$result = $service->save($artikelData);

if ($result['erfolg']) {
    $_SESSION['erfolg'] = 'Artikel gespeichert!';
    redirect to detail.php?id={$result['id']};
} else {
    $_SESSION['fehler'] = $result['fehler'];
    $_SESSION['formdata'] = $artikelData;
    redirect back to neu.php;
}
```

#### 3. Service (Validation + Business Logic)
```php
// src/modules/artikel/ArtikelService.php
public function save(array $data): array
{
    // 1. Validate
    $errors = $this->validiere($data);
    if (!empty($errors)) {
        return ['erfolg' => false, 'fehler' => $errors];
    }

    // 2. Extract prices (they're separate table)
    $bruttoVk = $data['brutto_vk'] ?? null;
    $nettoVk  = $data['netto_vk'] ?? null;
    unset($data['brutto_vk'], $data['netto_vk']);

    // 3. Delegate to repository
    $id = $this->repo->insert($data);

    // 4. Handle related data (prices, variants)
    if ($bruttoVk && $nettoVk) {
        $this->repo->insertPreis($id, (float)$bruttoVk, (float)$nettoVk);
    }

    return ['erfolg' => true, 'id' => $id];
}

private function validiere(array $data): array
{
    $errors = [];

    if (empty($data['artikelnummer'])) {
        $errors[] = 'Artikelnummer ist Pflichtfeld';
    } else {
        // Check uniqueness (exclude self on update)
        if ($this->repo->findByArtikelnummer($data['artikelnummer'], $data['id'] ?? null)) {
            $errors[] = 'Artikelnummer existiert bereits!';
        }
    }

    if (empty($data['name'])) {
        $errors[] = 'Name ist Pflichtfeld';
    }

    return $errors;
}
```

#### 4. Repository (Pure DB Access)
```php
// src/modules/artikel/ArtikelRepository.php
public function insert(array $data): int
{
    $stmt = $this->db->prepare("INSERT INTO artikel (artikelnummer, name, ...) VALUES (...)");
    $stmt->execute($data);
    return (int)$this->db->lastInsertId();
}

public function findByArtikelnummer(string $num, ?int $excludeId = null): array|false
{
    // For update, exclude self: ... AND id != :exclude_id
    // Always use prepared statements with named parameters
}
```

#### 5. Controller (Optional – currently skipped in views)
```
Thin wrapper, rarely used in this project currently.
Views call Service/Repository directly for simplicity.
```

### Form Repopulation Pattern

When validation fails, **never lose user input**:

```php
// View: neu.php
$fehler = $_SESSION['fehler'] ?? [];           // Error messages
$formdata = $_SESSION['formdata'] ?? [];       // Original $_POST

// Helpers to restore state:
function old(string $field, array $formdata, string $default = ''): string {
    $value = $formdata[$field] ?? $default;
    return htmlspecialchars((string)($value ?? $default));
}

function selected(string $field, string $value, array $formdata): string {
    return ((string)($formdata[$field] ?? '')) === $value ? 'selected' : '';
}

// HTML:
<input type="text" name="name" value="<?= old('name', $formdata) ?>">
<select name="artikeltyp">
    <?php foreach ($artikelTypen as $typ): ?>
        <option value="<?= htmlspecialchars($typ['code']) ?>" <?= selected('artikeltyp', $typ['code'], $formdata) ?>>
            <?= htmlspecialchars($typ['name']) ?>
        </option>
    <?php endforeach; ?>
</select>
// $artikelTypen kommt von $service->getAllArtikelTypen()

// Handler: speichern.php
$_SESSION['fehler'] = $result['fehler'];
$_SESSION['formdata'] = $_POST;
header('Location: neu.php');  // Back to form, helpers restore values
```

### Service Return Value Pattern

All Service methods follow this structure:

```php
public function save(array $data): array
{
    // On success:
    return ['erfolg' => true, 'id' => $newId];

    // On error:
    return ['erfolg' => false, 'fehler' => ['Error 1', 'Error 2']];
}

public function update(array $data): array
{
    return ['erfolg' => true];  // or ['erfolg' => false, 'fehler' => [...]]
}
```

Handler checks `$result['erfolg']` and either redirects to success page or repopulates form.

### Database & PDO

```php
// src/core/Database.php
class Database
{
    private static ?PDO $instance = null;

    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $config = require __DIR__ . '/../../config/database.php';
            $dsn = "mysql:host={$config['host']};dbname={$config['dbname']};charset={$config['charset']}";
            self::$instance = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }
        return self::$instance;
    }

    private function __construct() {}  // Prevent instantiation
}

// Repository usage:
$this->db = Database::getInstance();

// ALWAYS use prepared statements:
$stmt = $this->db->prepare("SELECT * FROM artikel WHERE id = :id");
$stmt->execute(['id' => $id]);

// NEVER embed variables:
// WRONG: "WHERE id = $id"
// RIGHT: "WHERE id = :id" then execute(['id' => $id])
```

### Security

- **Always prepared statements** with named parameters (`:id`, `:name`)
- **Never concatenate** variables into SQL
- **Convert empty strings to NULL** before insert/update (data integrity)
- **Escape HTML output** with `htmlspecialchars()` in templates
- **config/database.php** is in .gitignore – credentials never committed

### Lager Module: Goods Receipt Flow

```php
// 1. Form: lager/wareneingang.php
// - EAN scan via JavaScript → variante_suche.php API
// - Select warehouse, charge (important for yarn!), quantity

// 2. Handler: lager/wareneingang_speichern.php
$service = new LagerService();
$result = $service->wareneingang([
    'artikel_varianten_id' => 5,
    'lager_id' => 1,
    'menge' => 10,
    'charge' => 'LOT-2024-001',
]);

// 3. Service: LagerService::wareneingang()
// - Validates input
// - Gets current stock: getBestand($varianteId, $lagerId)
// - Calculates new stock: bestandNachher = bestandVorher + menge
// - Upserts lagerbestand (INSERT ... ON DUPLICATE KEY UPDATE)
// - Inserts movement record in lager_bewegungen (audit trail!)

// 4. Database state:
// lagerbestand: Updated stock + charge info
// lager_bewegungen: Immutable log of movement (bestand_vorher, bestand_nachher always tracked)
```

## Update 2026-12-11: MeaLana-Startseite (Menü, Kacheln, Slider), Mega-Menü, NahtlOS-Fußleiste, Hersteller-Namen – 1.0.48 + 1.0.49 LIVE, Connector 1.15.2 überall

Details in `.claude/memory/project_mealana_shop_design.md`, `feedback_connector_gleich.md`. Migrationen **283–284**, nächste **285**.
- **MeaLana (neu.mealana.at) aus dem Live-ERP:** Menü mit 11 Hauptpunkten (ERP #90–119, „Bücher“ gekürzt, damit ab 1280 px alles in eine Zeile passt, Sale in Koralle), 8 runde Kategorie-Kacheln mit Produktfotos (JTL-Kategoriebilder nur 150×150), 4 Slides als fertige Bilder 16:9 (Willkommen neu gerendert, Amigurumi, neue Telefonnummer, Woolness mit getauschtem Datum bis 07.03.2027). Grundstil: Slider in `.ml-hero` nicht 100vw, nur Snippet 72 neu schreiben mit `mealana_grundstil.js`.
- **„Shop connected with NahtlOS“** im Copyright aller 4 Shops (Link nahtlos.indranet.at).
- **1.0.48:** Hersteller-Umbenennung überträgt den Namen des pa_hersteller-Terms (vorher nur Beschreibung) + Migr. 283 (alle Hersteller einmal neu). ✅ Namen angekommen.
- **1.0.49 + Connector 1.15.2:** Mega-Menü je Hauptpunkt (eigenes Feld `shop_menue_punkte.mega`, Migr. 284 – NICHT `spalten`, das ist bei allen Nicht-Hersteller-Punkten fest 1), 2. Ebene = Spaltenüberschriften, max. 10 + „Alle anzeigen →“. Connector: „nur wenn Artikel drin“ zählt Unterkategorien (product_count_product_cat). Handbuch hochgeladen.
- **Regel (Jacky):** Connector immer in allen 4 Shops gleich – SOW/Bio/indra per Skript, MeaLana per Plesk.
- Systemwächter „Shop-Abgleich läuft seit 58 Min nicht mehr“ direkt nach dem Update = kein Start (Wartungsmodus + langer Hersteller-Lauf), danach von selbst weg.

## Update 2026-12-09: Verpackungen, Farbbilder + Lagerstatus im Shop, Lieferzeit wie JTL, Komplettabgleich-Fixes – 1.0.43 bis 1.0.47 LIVE

Details in `.claude/memory/project_verpackungen.md`, `project_mealana_shop_design.md`, `project_lieferzeit.md`. Migrationen **280–282**, nächste **283**.
- **Verpackungen am Packplatz** (Migr. 280, ARA-Mengen, Schalter aus) + Systemwächter/verständliche Fehlermeldungen (1.0.43).
- **Farbauswahl im Shop (Connector 1.15.0/1.15.1, alle 4 Shops):** Variantenbilder statt Namen bei Achsen „Farbe…“, Raster N je Reihe je Kanal (Migr. 281, Standard 6 / Handy 4), festes Fenster mit senkrechtem Scrollbalken, eigene Tooltips. Lagerstatus: ÜV bei Bestand 0 = grau gestrichelt + Hinweis „wird nachbestellt“ (Produkt, Warenkorb, Bestellung/Mail); ohne ÜV = blass + schwarze Diagonale, klickbar mit Benachrichtigung; Auslauf bei 0 = weg.
- **Lieferzeit wie JTL** (Migr. 282, `src/modules/shop/LieferzeitService.php`): lagernd = Kanaltext („2–4 Werktage“), nicht lagernd + ÜV = Lieferanten-Tage + Bearbeitung (4), ohne Lieferanten-Tage Standard (14); Modus am Vater berechnet/standard/manuell, alles Werktage, je Kanal einstellbar. Shop über Germanized `delivery_time {id}` (Connector-Route `nahtlos/v1/lieferzeiten`), variabler Vater braucht den Lagerware-Text. Belege + AB-Mail nehmen die berechnete Lieferzeit.
- **1.0.46:** Komplettabgleich „alle Artikel neu“ (sonst gehen nur fällige Artikel hinaus).
- **1.0.47:** Endlosschleife im Komplettabgleich (neu.mealana): Merkmal-Prüfwert hatte eine zwei Ebenen tief korrelierte Unterabfrage → MariaDB-Subquery-Cache rechnete in der Fällig-Liste mit Werten anderer Artikel. Jetzt zwei getrennte Unterabfragen (gleiche Werte); Abbruch nach 3 gleichen Durchläufen mit Artikelnummern. **Lehre:** keine über mehrere Ebenen korrelierten Unterabfragen.
- Alle 4 Shops abgeglichen + geprüft; ohne Lieferzeit nur Downloads, Workshops, Entwürfe.

## Update 2026-12-08: Umzug der Woo-Shops, MeaLana-Woo vorab, schwarze JTL-Bilder, Connector 1.14.2, Paket 1.0.42 LIVE

Details in `.claude/memory/project_wp_server_neu.md`, `project_1_0_check.md`.
- **Neuer WP-Server** 193.109.57.4 (hosttech Plesk, LiteSpeed): bio-wolle, SOW, indra umgezogen und abgeglichen. MeaLana-Woo vorab aufgebaut (öffentlich noch JTL, Live-ERP-Kanal über https://neu.mealana.at, „Bald verfügbar“), Design nach Entwurf, Filter-Seitenleiste.
- **Connector 1.14.2** (Filterfenster-Teile am Computer unsichtbar) in SOW/Bio/indra. MeaLana: Plugin-Upload gibt 403, Plugin-Editor scheitert an der Loopback-Prüfung (mealana.at = JTL) → Jacky lädt per Plesk hoch.
- **Paket 1.0.42 LIVE** (keine Migration): Einstellungen → Kanäle „Verbindung testen“ (`ShopVerbindungstest::AKTUELLER_CONNECTOR` bei jedem Connector mitziehen), WebP mit Transparenz auf Weiß (`BildVerarbeitung::aufWeiss`), Skript `scripts/bilder_ersetzen.php` (reparierte Bilder per JTL-CSV + Bildvergleich dem richtigen ERP-Bild zuordnen, Sicherung, Shops neu markieren).
- **Schwarze Bilder aus dem JTL-Export** (Transparenz → Schwarz): 404 per Flood-Fill repariert (`import/Bilder_repariert`), am Live 285 ersetzt, Rest = Artikel auf Babsis Ausschlussliste.
- **Offen:** Bilder in den Shops prüfen, MeaLana 1.14.2 per Plesk, Mega-Menü + ERP-Hauptmenü MeaLana nach vollem Upload, Garn des Monats, Logo-Vektor, Fußzeile „Shop connected with NahtlOS“, cron/workshops.php, Online-Handbuch hochladen.

## Update 2026-12-07: Neues Modul Workshops & Kurse – Schritt 1 (Termine, Planung, Auftrag, Kasse) + Schritt 2 (Shop) gebaut

Details in `.claude/memory/project_workshop_modul.md`. Migration **276** (nicht live, nach Abnahme auf Dev mit ALTER um `workshop_teilnehmer.storno_art` ergänzt), nächste **277**. Lizenzmodul `workshops`. Notiz `docs/versionen/1.0.41.md`.
- **Aufbau:** Artikeltyp WORKSHOP (Vater), jeder Termin = Kind-Artikel (Achse „Termin“) + `workshop_termine`/`workshop_einheiten` (mehrteilig), Plätze über `workshop_teilnehmer` (Name verschlüsselt, BLOB), Kursorte, Vorgaben je Workshop. Code: `src/modules/workshops/`, `public/workshops/`.
- **Schritt 1:** Reiter 🎓 Termine im Artikel (Kalender, Serie, Kursleitung eigen/Gast Honorar/Gast Partner), Verkauf → 🎓 Workshops (Planung, Teilnehmer pflegen, umbuchen, abmelden, Druckliste, Kursorte). Auftrag prüft Plätze + gleicht Anmeldungen an Positionen an (`auftragAbgleichen`), Storno gibt frei, Karte „Workshop-Teilnehmer“ im Auftrag. Kasse: freie Plätze statt Lagerbestand, voller Termin abgelehnt, Plätze nach dem Bon gebucht. Abmelden: Platz bleibt verrechnet (`storno_art`), bis Menge verringert/gutgeschrieben – Rückfrage + gelber Hinweis im Auftrag. `cron/workshops.php` (Namen nach 12 Monaten löschen).
- **Klicktest Jacky (Auftrag + Kasse):** Fixes eingebaut (Kasse „Lagerbestand 0“, Abmelden ohne Gutschrift, Zahlung buchen fragt jetzt nach).
- **Schritt 2 Shop:** Variation je Termin, Woo-Bestand = freie Plätze (0 nach Anmeldeschluss), Meta `_nahtlos_workshop`/`_nahtlos_termin`, Sync-Markierung bei jeder Änderung, `cron/shop_sync.php` → `shopZeitwechsel`, Bestellimport übernimmt Namen. **Connector 1.12.0** (`D:/ERP/pakete/nahtlos-connector-1.12.0.zip`): Namen je Platz, Menge fest, FAGG-Hinweis + Pflicht-Häkchen. **Plugin noch in keinem echten Shop getestet.**
- **Morgen (2026-12-08):** Shop-Test mit Jacky (Test-Shop + Dev-Kanal wählen), dann Schritt 3 (Mails mit .ics, Erinnerung, Warteliste, Stornoregeln, Zahlung vor Ort im Shop), Schritt 4 (JTL-Workshops übernehmen). Dev-Test-Workshop WS-TEST-CL (id 35201) bleibt bis dahin.
- **Vor Live:** neue Hauslizenz mit Modul `workshops`; `cron/workshops.php` im Aufgabenplaner (Dev + Live); FAGG-Text vom Rechtstext-Anbieter prüfen; Handbuchkapitel `workshops.md` hat noch keine Screenshots, nicht hochgeladen (Demo braucht Workshop-Daten).

## Update 2026-12-04: 1.0.38–1.0.40 LIVE, Handbuch online, Sicherungen zurückspielen, Retoure-Alter, Preisschild „ab“

Details in `.claude/memory/project_1_0_check.md`, `project_handbuch_webseite.md`. Migrationen **272–275**, nächste **276**.
- **1.0.38:** JTL-Archiv nie gemahnt, Zahlungsfilter „Offen“ + Bestellalter, Dashboard-Links auf die passenden Listen.
- **1.0.39** (Notiz `docs/versionen/1.0.39.md`): Vater-Bestand im Kopf, `Menge::text()`, Gutschein-Vorsilbe (272), Systemartikel + Schalter JTL-Übernahme (273), Kassier sieht Aufträge (274), Kunden immer mit Kundengruppe (275), Begriffe/Knöpfe vereinheitlicht, 📖 → Online-Handbuch, **automatische DB-Sicherung vor Importen** (`DatenbankSicherung::vorImport`, `storage/sicherungen`, 5 behalten).
- **1.0.40** (keine Migration): Sicherungen zurückspielen unter ··· → Updates (`DatenbankSicherung::liste/zurueckspielen`, vorher `rueck_*`-Sicherung, gesperrt bei Kassenbons/Nullbelegen seit der Sicherung – RKSV); Bestellalter bei Retouren (`RetoureAlter`, ab Versanddatum, rot > 20 Tage, Packplatz + Kasse); Preisschild „ab“ = günstigste Farbe (0 € zählt nicht).
- **Online-Handbuch öffentlich:** https://nahtlos.indranet.at/handbuch/ (bauen `docs/handbuch-online/bauen.py`, hochladen `tools/handbuch/hochladen.py`), Link auf der Webseite, `/entwurf/handbuch/` → 301. `HANDBUCH_URL` geändert → kommt mit 1.0.41.
- **Offen:** Babsis Handbuch-Korrekturen bei Bedarf einpflegen; Jacky meldet Auffälligkeiten aus dem Live.

## Update 2026-12-02: Auslauf-Fix, Lang-Import, Farbfamilie + Nadelstärke-Filter, Shop-Filter in allen 3 Shops – 1.0.35/1.0.36 LIVE, 1.0.37 gebaut

Details in `.claude/memory/bug_auslauf_vater_speichern.md`, `project_lang_import.md`, `project_shop_anzeige_merkmale.md`. Migrationen **269–271**, nächste **272**.
- **1.0.35 (LIVE):** Vater speichern setzte die Auslauf-Markierung ALLER Kinder auf den Vaterwert (`propagateAuslaufZuKindern`). Jetzt nur bei Änderung am Vater über `setAuslaufKinder/removeAuslaufKinder` (auslauf_mit_vater). `scripts/auslauf_wiederherstellen.php --quelle=<db>` holt Markierungen aus einer Sicherung – Live: 175 Farben aus 30.11. zurück.
- **1.0.36 (LIVE) Lang-Import:** Auslauf-Farben bekommen Lief.-Nr. + EK; Lang immer Standard-Lieferant (andere bleiben Alternative); Väter mit Zusatz in der Nummer (`LY-1030 TC`) über gleichen Namen erkannt (vorher Duplikat); Kategorie je neuem Garn/Buch im Probelauf; fehlende Merkmale bei vorhandenen Garnen ergänzen (`MerkmalService::hatMerkmal/fehlendeAnKinder`); Pflegesymbole aus Langs Codes (`LangImportService::PFLEGE_CODES`, an Lang-Seiten abgelesen); Auszeichnung „mulesingfrei“. VPE bewusst nicht (keine Spalte).
- **Farbfamilie** (Migr. 269): `Farbfamilie.php` (Stichwörter → 14 Familien, ab 3 → bunt) + `FarbfamilieService` (Farbname aus Farb-Achse), automatisch bei neuen Varianten (`kopiereVaterRelationenZuKindern`), Lang aus Farbe_DE, nie vom Vater vererbt (`MerkmalService::NUR_KIND`), Shop-Produkt bekommt Familien aller aktiven Farben (Prüfwert `MERKMALE_HASH_AUSDRUCK` erweitert, ohne Massen-Abgleich). Bestand: `scripts/farbfamilien_setzen.php`.
- **Hersteller-Archivseite ohne GPSR-Block** (Migr. 270): Beschreibung leer, GPSR bleibt in formatted_address.
- **1.0.37 (gebaut, nicht live):** Merkmale/Werte per Ziehen ⠿, „↕ Verschieben nach“, A–Z (ganze Reihenfolge speichern, Seite springt nicht). Filter **Nadelstärke (Garn)** (Bereiche aufgefächert) + **Nadelstärke (Nadel)** (aus Stärke-Achsen/Name, 258 Schreibweisen) – Migr. 271, `Nadelstaerke.php` + `NadelstaerkeService`, Bestand `scripts/nadelstaerken_setzen.php`; Handwerte bleiben, wenn nichts erkennbar.
- **Shops:** Connector **1.11.3** in SOW, bio-wolle, indra-design: Filter-Seitenleiste (klassische Woo-Widgets, Blocksy `woo_categories_has_sidebar`), Knopf „Filter“ am Handy (Fenster), Gruppen eingeklappt, Spalte am Computer ein-/ausblendbar (Standard aus), Preis-Regler sichtbar + 1-€-Schritte. Einrichten weiterer Shops: `.claude-browser-tools/filter_einrichten.js` + `connector_111.js`.
- **Offen:** 1.0.37 am Live einspielen + `scripts/nadelstaerken_setzen.php --ausfuehren`; nicht erkannte Farbnamen (`storage/farbfamilien_nicht_erkannt.csv`) nachpflegen; SOFTHAIR-Pflege von Hand; MeaLana-Shop später genauso.

## Update 2026-12-01: Messe-Verbesserungen + Chargen-Fix, „Wieder verfügbar“, Kundenansprache du/Sie – 1.0.32 + 1.0.33 LIVE

Details in `.claude/memory/project_wieder_verfuegbar_benachrichtigung.md`, `project_kunden_anrede.md`, `bug_messe_chargen_verlust.md`. Migrationen **267–268**, nächste **269**.
- **Messe vorbereiten:** neueste Scans oben, Knopf „alle“ (auch je Charge / „Alle Chargen komplett“), Namenssuche für Artikel ohne EAN im Scan-Feld.
- **Fix Messe-Chargen (1.0.33):** Artikel mit Chargen ohne Chargenpflicht gingen ohne Charge zur Messe → `reduziereBestand(NULL)` nahm still die größte Charge (und begrenzte bei 0 → Menge erfunden), Rückkehr „ohne Charge“. Jetzt Chargen-Auswahl auch bei `hat_chargen`, `MesseSyncService::chargenAufteilen()` verteilt chargenlose Positionen auf echten Bestand. Live per JTL-Rückimport repariert; Skript `scripts/messe_chargen_reparieren.php` für künftige Fälle.
- **„Benachrichtigen, wenn wieder verfügbar“** (Migr. 267 `verfuegbar_wuensche`, `VerfuegbarWunschService`): Formular im Shop (Connector **1.10.2** auf indra/SOW/Bio, ausverkaufte Farben blass + durchgestrichen, Woo „ausblenden“ aus, Datenschutz ergänzt), Abholen im `cron/shop_sync.php`, Mail gebündelt je Adresse+Shop über **neuen Cron `cron/verfuegbar_benachrichtigen.php` täglich 07:00** (verfügbar = ohne Messe minus Reservierungen), Verkauf → 🔔 Wartelisten, Bestellvorschläge „🔔 x warten“. E-Mail nach Versand / 12 Monaten gelöscht.
- **Kundenansprache du/Sie** (Migr. 268, Einstellungen → System; MeaLana = du): `Anrede::t()` / Twig `a()` + `mails/_anrede.html.twig` in allen Kundenmails, Betreffzeilen, PDFs (AB/Rechnung/Korrektur/Mahnung), Bon, Kundenanzeige, Shop-Notizen. B2B + Rechtstexte bleiben „Sie“. **Neue Kundentexte nur noch über Anrede::t / a().**
- `tools/paket/bauen.php` stürzt manchmal mit PHP-Segfault ab (ZIP fehlt) → nochmal bauen und ZIP prüfen. Eingespielte Version nie gleich neu bauen → nächste Nummer.

## Update 2026-11-26: Merkmale/Pflege/Sale im Shop (1.0.31 + Plugin 1.9.0 live), Babsis Liste am Live bereinigt

Details in `.claude/memory/project_shop_anzeige_merkmale.md`, `project_artikel_benennung.md`. Migrationen **265–266**, nächste **267**.
- **Fixes:** Kanal-Legende im Kategoriebaum bleibt (sessionStorage), Merkmal-Auswahlfenster zeigt gesetzte Werte.
- **Pflegesymbole** +7 (Migr. 265, `PflegeSymbole.php`; Kopie im Plugin, Test `tests/pflege_symbole_test.php` prüft Gleichheit).
- **Merkmale → Woo** als globale Attribute (Migr. 266 `artikel_shops.merkmale_hash` für Fälligkeit; Pflege/Lauflänge/Maschenprobe nur Filter).
- **Connector 1.9.0** (alle 3 Shops): Pflege-Box, Badges GOTS/BIO/handgefärbt, „SALE xx%“ + „Alter Preis“ (Omnibus-30-Tage-Preis offen, Einstieg `nahtlos_vergleichspreis()`).
- **Live-Abgleich Babsis Liste:** Soll 1.572 Väter/Einzel – fehlende 46 nachimportiert (27 bewusst weggelassen: Test-/Hilfsartikel, JTL-Gutscheine, alte Indra-Schilder).
- **Neues Skript** `erp/scripts/artikel_liste_loeschen.php --datei=… [--ausfuehren]`: nie benutzte Artikel samt Kindern endgültig löschen (auch in Woo), benutzte nur deaktivieren. Live: 231 gelöscht, 17 deaktiviert (29 Farben mit SOW-Startbestand → Babsi entscheidet), Shops kontrolliert.
- JTL-Archiv-Aufträge sind am Live **noch nicht** importiert (fehlende Artikel → inaktiver Platzhalter `JTL-<Nr>`).

## Update 2026-11-22: JTL-Übernahme mit neuem Nummernschema gebaut, JTL-Bareingang an der Kasse, Paket 1.0.28

Details in `.claude/memory/project_artikel_benennung.md`, `project_1_0_check.md`. Migrationen **258–263**, nächste **264**.
- **Hersteller:** `kuerzel` (max. 3) + `weitere_namen` (Migr. 258/259), `HerstellerRepository::namensIndex()` in allen Importen (JTL „DROPS“ → DROPS Design).
- **Schema-Logik** `src/modules/import/ArtikelBenennung.php` (rein, ohne DB): `LN-113-0001`, „Vater farbe [Art] (0001)“, Nadeln Nummer bleibt; Option `nr_fest` für vorgegebene Vaternummer.
- **Babsis Liste** `JtlImportListe` (import_ausschluss 254, import_umbenennung 260, import_geprueft 261, import_vorgabe 262) – gemeinsam für Vorschau `artikel/jtl_benennung.php` (+ `js/jtl_benennung.js`, ✎ Nummer/Hersteller vorgeben) und JTL Vater+Kind-Import (Häkchen „Liste anwenden“, Sperre doppelte/zu lange Nummern, Umnummerierung alter JTL-Nummern).
- **JTL-Nummer** in `artikel_externe_referenzen` ('jtl_nr', 'jtl' = kArtikel); `ArtikelRepository::findIdByJtlNr/indexFuerJtlNummern/jtlNummernJeId` → Lagerabgleich (Export schreibt JTL-Nr), Archiv-/Bilder-/Merkmale-Import, Kasse + Offline-Kasse (SW-Cache v7).
- **VarKombi-Generator** (artikel/detail.php Tab Varianten) nach Schema; alte `varkombi_generator.php` leitet um.
- **Kasse 🧾 JTL-Rechnung bezahlen** (Migr. 263 `kassen_bon_positionen.fremd_beleg_nr`, Pseudo-Zahlungsart `jtl_verrechnung` für das Gegenkonto im Export).
- **Datentransfer** Teil `jtl_liste` (spiegelt die Liste, Hersteller + Kürzel nachziehen).
- Dev: Farbwerte bereinigt (klein, „weiß“, Doppel aufgelöst) – Skripte in `import/Babsi_Auswertung_2026-11-22/`.
- **Paket 1.0.28** gebaut (`website/` ab jetzt ausgeschlossen). Checkliste/Ablauf: `docs/umstellung/JTL_Laden_aufs_ERP.md`.
- **Morgen Abend (23.11.):** Babsis Liste fertig → Jacky spielt 1.0.28 im Live ein, dann `datentransfer jtl_liste`, dann Artikelimport je JTL-Kategorie.

## Update 2026-11-21 (Abend): Babsis Artikel-Ausschlussliste + neues Benennungsschema (Planung, noch kein Code)
- Babsis Liste ausgewertet → `import/Babsi_Auswertung_2026-11-21/` (11.591 von 20.718 MeaLana-Artikeln, 117 Umbenennungen, Prüfliste beantwortet). Babsis Excel-Datei hat 6.936 GTINs zerstört (wissenschaftliche Schreibweise), darum nur Schlüssel + neue Nummern daraus verwenden, Daten aus dem JTL-Original.
- Neues Schema (Babsi/Jacky): Artikelnummer `Herstellerkürzel-Vater-Kind` (Kind 4-stellig, z. B. LN-113-0001), Name `Vater Farbe [Art] (Nummer)`. Art (Uni/Mix) kommt über Unter-Gruppen der Farb-Achse.
- Betrifft Kind-Generator (`public/artikel/varkombi_generator.php`) und JTL-Importer. Vorschlag: JTL-Nummer/kArtikel im ERP speichern statt in JTL umbenennen (Lagerabgleich, Archiv-Import, Kassen-Scan).
- Offene Fragen + Reihenfolge: Memory `project_artikel_benennung.md`. **Hier am 2026-11-22 weitermachen.**

## Update 2026-11-12 (Abend): Kuvert-Etikett, Merkmale neu, Preisschilder-Werkstatt, Paket 1.0.9

Details in `.claude/memory/project_kuvert_etikett.md`, `project_preisschilder.md`. Migrationen **233–235**, nächste **236**.
- **Kuvert-Etikett** für fertige Schilder (A4, 2 × 210 × 148 mm): Bild, Aufbau, Preis, Artikelnummer als Code 128 (`KuvertEtikettService`, `konfigurator/kuvert_etikett.php`). Kasse sucht scan-tolerant (ß/? → -, Y↔Z, online + offline).
- **Merkmale neu (Migr. 233):** Slugs wollqualitaet, zusammensetzung, gewicht_laenge, lauflaenge_bereich (auto), nadelstaerke, maschenprobe, maschenprobe_10cm (auto, Babsi: bleibt neben Drops-Garngruppe), garngruppe, auszeichnung (BIO/GOTS/Handgefärbt), pflege (`merkmal_werte.symbol`). `MerkmalService`: Vater vererbt an Kinder, Bereiche ableiten, Werte zusammenführen, Massenaktion „Merkmal setzen“. Auswahlfenster mit Suche + neuer Wert.
- **JTL-Merkmal-Import:** `php scripts/jtl_merkmale_import.php <Artikelmerkmale.csv> [--dry-run]` (Ameise-Export). Dev: 9.753 von 11.893 Artikeln, 9 Väter mit uneinheitlichen Farben; JTL-„Pflegeanleitung“ (Garnnamen) ignoriert. **Live noch nicht gelaufen.**
- **Preisschilder** (`src/modules/schilder/`, `public/schilder/`, Vorlagen `templates/dokumente/preisschild/`): Messe-Schild (8/A4, 95 × 60 mm wie die alte Vorlage, Messepreis %, QR), Laden-Schild (Hausfarbe, Bild, Pflegesymbole `PflegeSymbole.php`, Badges Aktion/Auslauf/Letzte Chance/Neu/Handgefärbt/BIO/GOTS), Tischaufsteller (A4 quer, Klappkarte, großer QR), IVAR-Streifen (40 × 150 mm), Anhänger (50 × 90 mm, Code 128) + **Anhänger ohne Artikel** für Babsis Strickstücke (Migr. 235, `strickstuecke.php`). Grundpreis bei Garn immer je kg. Einstiege: Messe vorbereiten (🏷), Artikelliste-Massenaktion, Artikel → Preisschilder.
- **Druckprotokoll (Migr. 234 `preisschild_drucke`) + „Schilder veraltet“** (`schilder/veraltet.php`, Dashboard-Hinweis): Preis/Aktion/Texte/Badges geändert → nachdrucken oder „ist erledigt“; Messe-Schilder standardmäßig ausgeblendet.
- `PdfGenerator::alsString(..., 'landscape')` neu; `BelegBilder::vorschau(..., $pixel)`.
- **Paket `nahtlos-1.0.9.zip`** gebaut (Commit 83aa61b). Beim Bau: Git-Index wegen CRLF aufgefrischt (kein Inhalt geändert), `erp/VERSION` war in Git noch 1.0.0 → jetzt 1.0.9.
- **Nächste Schritte:** 1.0.9 auf Live einspielen, dort Merkmal-Import (erst `--dry-run`), Pflegesymbole per Massenaktion pflegen; Scanner-Test Kuvert-Etikett; weiterhin offen von heute früh: Testbestellungen SOW + Bio, Wartung aus, Startbestand.

## Update 2026-11-12: SOW-Startseite + 301, bio-wolle.at komplett aufgebaut, 1.0.5–1.0.8

Details in `.claude/memory/project_sow_umstellung.md`, `project_bio_wolle_aufbau.md`, `project_update_mechanismus.md`.
- **SOW:** Startseite (Seite 3532), Menü/Slides/Kacheln im Live-ERP (Claude per Tunnel 10.13.13.1, Benutzer „Jarvis extern“), Kategorie-Basis `/kategorie/`, 301 + robots (Snippet 3533), Produktkarten wie indra. Füllmenge „50 g“ statt „0,05 kg“ (Snippet `fuellmenge_in_gramm.php`, auch Bio).
- **bio-wolle.at (WordPress neu, eigener Server):** Plugins/Einstellungen/Rechtsseiten/Steuern/Versand von SOW, Blocksy in Tanne hell, Nunito + Fraunces lokal, Fußband (Gewährleistung klein + Popover, Widerruf überall), SMTP shop@bio-wolle.at, Komplettabgleich (20 Väter), ERP-Menü, 6 Kacheln, Hero-Slide, Startseite nach Entwurf (`shop/wp-snippets/bio_startseite_inhalt.html`), 301 für 164 alte JTL-Adressen (Snippet 1108). Bank + PayPal von Jacky.
- **Wartung:** Beide Shops hinter 503-Wartungsseite (SOW Snippet 25, Bio Snippet 1109); Go-Live = Snippet deaktivieren. Offen: Testbestellung je Shop.
- **indra-design:** Gewährleistungsetikett klein im dunklen Fußband.
- **Pakete:** 1.0.5 (Artikel → Grundpreise, Import vererbt Grundpreis-Felder), 1.0.6 (Fix „Stk.“/JSON), 1.0.7 (Bilder nach EXIF-Drehung ausrichten), **1.0.8** (Artikel → GPSR-Texte: JTL-GPSR-Blöcke aus Beschreibungen entfernen, ~2.700 Artikel, mit Sicherung). Keine Migration; nächste weiter **233**.
- **Auf der Liste (Update-Weg, vor Kunden):** veraltete Dateien beim Update entfernen; „Was ist neu“ inkl. Zwischenversionen.
- **Nächste Schritte:** Jacky: 1.0.8 auf Live, GPSR-Texte prüfen/entfernen (Adressen hatnut/Sonstige nachtragen), Testbestellungen SOW + Bio, dann Wartung aus. Neue Session: Schilder + Preisschilder-Modul (`project_preisschilder.md`).

## Update 2026-11-11: SOW-Shop aufgebaut, Artikelimport Live, 1.0.2–1.0.4 (JTL-Abgleich, Schild-Bausteine)

Details in `.claude/memory/project_sow_umstellung.md`, `project_jtl_parallelbetrieb.md`, `project_konfigurator_modul.md`, `project_1_0_check.md`.
- **sockenwolle-online.at (WordPress neu):** Woo, Germanized, Blocksy (Weinrot), WPCode, WP Mail SMTP (shop@sockenwolle-online.at), NAHTLOS Connector 1.6.0; Einstellungen und Rechtsseiten von indra übernommen; hinter Wartungsseite (Snippet 25, beim Go-Live abschalten). PHP memory_limit 512M nötig.
- **SOW-Artikel ins Live-ERP importiert** (89 Väter, 1.289 Kinder, 122 Einzelartikel, Kanal SOW). Stolpersteine: fehlende Warengruppen (`erp/database/artikelgruppen_mealana.sql`), Stammdaten ohne Kinderzeilen, **max_input_vars = 1000 schneidet das Import-Formular still ab** → Live auf 20000, Sperre gebaut. Skript `scripts/import_zuruecknehmen.php` (--shop=slug|keiner --seit).
- **Entscheidung Parallelbetrieb:** MeaLana-Shop + Laden bleiben vorerst auf JTL, SOW im ERP. **Lager → JTL-Abgleich** (Migration 231): Schritt 1 ERP→JTL als Ameise-QuickSync-Datei („Neuen und alten Lagerbestand addieren“, Delta = ERP jetzt minus JTL-Basis je Artikel/Lager/Charge; ohne Charge zuerst chargenlos, dann älteste Charge), Schritt 2 JTL→ERP (eigener Export `docs/jtl/Lagerabgleich_ERP.sql`, Ziel = JTL + ERP-Änderungen seit dem Export, Korrekturbewegungen). Sperren, Plausibilitätsprüfung, nur Artikel aus der JTL-Datei. Erstabgleich = Startbestand.
- **Konfigurator (Migration 232):** Artikel → Schild-Bausteine (Kürzel + Rohmaterial zentral je Achse/Wert, Ampel; Material leer → im Shop ausgegraut, Kasse Hinweis); „Fertiges Schild anlegen / einbuchen“ (Artikelnummer aus Kürzeln, max. 30 Zeichen, gleiche Kombination = derselbe Artikel); „Optionen auf andere Layouts übertragen“ (Abgleich über Wert-Text, Bedingungen umgeschlüsselt, Probelauf). Picker-Snippet 34170 auf indra-design aktualisiert.
- **Pakete:** 1.0.2 (Mail je Kanal, Überlastung), 1.0.3 (Kategorie-Zuordnung beim JTL-Import, Migr. 230), **1.0.4 live** (Migr. 231 + 232). Nächste Migration: **233**.
- **bio-wolle gesichert:** `import/bio_jtl_urls/UEBERSICHT.md` (168 alte Adressen) für spätere 301-Weiterleitungen; darf abgeschaltet werden.
- **Nächste Schritte:** JTL-Export „Lagerabgleich_ERP“ anlegen + Erstabgleich (Jacky); **2026-11-12 SOW-Startseite laut Entwurf + ERP-Hauptmenü**; Weiterleitungen SOW (`import/sow_jtl_urls/`), PayPal, Go-Live SOW. Später: Preisschilder-Modul (`project_preisschilder.md`).

## Update 2026-11-10: Live-Tag 1.0 — Live-ERP neu, indra-design angebunden

Details in `.claude/memory/project_1_0_check.md` (Abschnitte „Live-Tag 2026-11-10“), `project_infrastruktur.md`, `project_backup_strategie.md`.
- **Paket `nahtlos-1.0.1.zip`** (`D:\ERP\pakete\`, Commit 811e738): Baseline 1.0 + Migrationen 223–228 + Datentransfer. „Was ist neu“ in `docs/versionen/1.0.1.md`.
- **Live-ERP neu installiert** (C:\ERP\mealana, neue DB `mealana_erp`, alte als `mealana_erp_alt`, neuer encryption-Schlüssel), Assistent mit Babsi, Hauslizenz L-100001-19.
- **indra-design.at:** vorher geleert (119 Produkte, Kategorien, Attribute, 249 Produktbilder; Skript `.claude-browser-tools/wp_shop_leeren.js`), **Dev-Kanal 4 pausiert**, Dev-Zugänge widerrufen; Indra-Artikel per `scripts/datentransfer.php` (185 Artikel, 345 Kategorien, Slider, Menü) ins Live-ERP, neuer Woo-Schlüssel + App-Passwort „NAHTLOS ERP Live“, Komplettabgleich → **119 Produkte / 66 Varianten** im Shop.
- **Hosting-Fehler beim ersten Abgleich:** Batch 50 → 502 (nginx) / 503 → Woo legte trotzdem an, ERP meldete „doppelte Artikelnummer“. Lösung: „Fehler abgleichen“ + Batch 10. Ein per Task-Manager beendeter Komplettabgleich hinterlässt `shops.bulk_import_aktiv = 1` → per SQL zurücksetzen.
- **Shop zeigt vorerst nur Schilder:** „Nicht vorrätige Artikel ausblenden“ = ja und noch kein Startbestand im Live-ERP — kein Fehler.
- **Cron am Live** (Aufgabenplanung-Ordner „NAHTLOS“, /ru SYSTEM): Shop-Sync 15 min, Mahnwesen/Gutschein-Versand/Fachmiete 06:00–06:10, Lagerwert 23:30, **Sicherung täglich 23:45** (`C:\ERP\sicherung_taeglich.bat` → `E:\ERP-Sicherung\taeglich`, 30 Tage). BFR + Z-Bon erst beim Kassenstart.
- **WireGuard:** Babsis Laptop = 10.13.13.4; neue Stolpersteine in `docs/installation.md` Anhang C (Server-Adapter „Öffentlich“ → Private setzen; „Allgemeiner Fehler“ = Client/AllowedIPs).
- **Für 1.0.2 gesammelt:** Superadmin-Schritt doppelt nach create_admin.php, „Passwort anzeigen“, Steuer-Knopf „Standard speichern + weiter“, Abbrechen-Knopf für den Komplettabgleich, Abgleich bei 502/503 automatisch warten + per SKU prüfen.
- **Nächste Schritte:** Startbestand einbuchen, Testlauf der Sicherung bestätigen, Test-Wiederherstellung, Paperless/IBAN/Mail-Einstellungen fertig, Hosting-Paket vor SOW klären.

## Update 2026-11-05: Shop-Slider, Kacheln + Hauptmenü aus dem ERP, SOW-Logo

Details siehe `.claude/memory/project_newsletter_slider_ideen.md`, `project_shop_menue.md`, `project_sow_shop_design.md`. Handbuch `docs/handbuch/16_shop_slider.md` + `bedienungsanleitung.php` (#artikel-slider, #artikel-menue).
- **Grundsatz:** Das ERP ist die einzige Quelle der Wahrheit für Slider, Kacheln und Hauptmenü, je Shop (indra-design, SOW, MeaLana, bio-wolle). Footer-Menüs bleiben in WordPress.
- **Migration 224 `shop_slides`** (Startseite + Kategorie-Banner; Bild und Text getrennt oder „Fertiges Bild“; Desktop- und Handy-Bild; Sichtbarkeit immer/Zeitraum/solange Aktion läuft) + Recht `slider.verwalten`. **225:** Position `kachel` (Startseiten-Kacheln). **226 `shop_menue_punkte`** (max. 3 Ebenen; Typen kategorie, hersteller_alle, hersteller, artikel, url; Unterkategorien automatisch, nur wenn Artikel drin, Hersteller in Spalten). Nächste Migration: **227**.
- **Code:** `src/modules/slider/` (Slider- + Menue-Repository/-Service), `public/slider/` (liste, index, menue, *_aktion), JS `slider.js` + `slider_menue.js`. Menü: Artikel → 🖼 Shop-Slider / 🧭 Shop-Menü. `WooCommerceClient::connector()` meldet 404 als „Plugin nicht installiert“.
- **WP-Plugin „NAHTLOS Connector“ 1.4.0** (`shop/wp-plugin/nahtlos-connector/`): REST `nahtlos/v1/status|slider|menue`, Shortcodes `[nahtlos_slider]` + `[nahtlos_kacheln]`, Kategorie-Banner, Menü „NAHTLOS Hauptmenü“ mit dynamischem Filter (Hersteller, leere Punkte weg). Zeitsteuerung im Browser, weil WP Super Cache ohne WP-Cron ausliefert.
- **Cron `shop_sync.php`:** überträgt täglich Aktions-Slides neu und das Menü, wenn sich Kategorien geändert haben.
- **Live auf indra-design.at:** Startseite 34243 mit 3 Slides + 7 Kacheln, Menü an menu_1 + menu_mobile (altes „Indra Hauptmenü“ 8722 noch vorhanden). Hersteller-Spalten + „nur mit Artikeln“ erst per Stub getestet → echt mit SOW testen.
- **Live-Neuaufsatz:** Migrationen 224–226 mitnehmen; Slides/Kacheln neu übertragen (Bilder hängen an Dev-Medien-IDs).
- **SOW-Logo:** Vektor Variante A Weinrot in `shop/branding/sockenwolle/` (Andika in Pfade, `logo_bauen.py`), Startseiten-Entwurf gebaut. Hausfarben: MeaLana blau, SOW weiches Rot, bio-wolle grün. Final: Schrift A Weinrot + Babsis rote Norweger-Socke aus ihrem Canva-Entwurf, als Vektor nachgezeichnet.

## Update 2026-11-04: indra-design.at Sortiment + Shop-Kategorien

Details siehe `.claude/memory/project_indra_design_shop.md`, `project_indra_sortiment.md`, `project_preise.md`.
- **Sortiment (Dev, Kanal 4):** 22 Weihnachtsanhänger `ID-XM-*` (3,50 €, Pappel) + 2 Metalldosen `ID-DO-*` (7,90 €, Kleinserie); Schilder-Fotos; Motivkatalog November 2026 (33 Seiten, E-Codes = runde Kork-Labels).
- **Shop-Snippet 34685** „4 für 12 € gemischt“ für Kategorie `weihnachtsanhaenger` — Rabatt in den Positionspreisen (ERP-Import übernimmt Positionspreise). Kopie `shop/wp-snippets/`.
- **Migration 223 `shops.wurzel_kategorie_id`** — Einstellungen → Kanäle „Kategorien im Shop ab“: Wurzel wird im Shop nicht angelegt (Term gelöscht), Unterkategorien = Hauptkategorien. indra-design = IndraDesign 420. **Auf Live nach Neuaufsatz setzen!** Nicht verwechseln mit Shop-Sichtbarkeit (blendet ganzen Ast aus).
- **Sync zählt Woo-Kategorien neu** (`WooCommerceClient::zaehleKategorienNeu()`), wenn Kategorien angelegt/geändert wurden — sonst fehlen Oberkategorien ohne eigene Produkte.
- ERP-Kategorien unter IndraDesign: Saisonales 433 → Weihnachten 431; Sonstiges 434 (Kraut und Rüben, z.B. Dosen).
- Shop: Menü bricht 2-zeilig um, Mobilmenü = Hauptmenü, Startseite 7 Kacheln (4+3). **WP Super Cache nach Menü-/CSS-Änderungen leeren.**
- **Vorgemerkt:** Mengen-Aktionen „X für Y gemischt“ + BOGOF in Kasse und Shop (nach Soft-Launch, spätestens vor Kassen-Umstellung aufs ERP); Saison-Kategorien mit Zeitraum „sichtbar von/bis“.

## Update 2026-10-08: Kasse-Punkte 1–3 (Geräte-Sperre, Artikelgruppe für Divers, Papier-Messe)

Details siehe `.claude/memory/project_kasse_naechste_punkte.md`. Migrationen 201–202.
- **Signatur-Kasse an Gerät gebunden** (Punkt 3): stiller K1-Fallback in `ArbeitsplatzService::aktuelleKasseId()` entfernt (Ursache: K3-Laptop lief nach Login als K1 → unsignierte Belege). Neue **IP-basierte Geräte-Sperre** `geraetePruefung()`: Host aus `kassen.bfr_url` = das Gerät — Signatur-Kasse nur von dort, dieses Gerät nur als seine Signatur-Kasse. Neu-Binden per Manager-PIN, IP-Wechsel über bestehendes "BFR-URL ändern". Klicktest ✅.
- **Artikelgruppe für Divers + Schnellwahl** (Punkt 1, Migration 201): Divers-Dialog mit Gruppen-Kacheln/Steuer-Tasten/Numpad, Mengenvorwahl wirkt jetzt; Schnellwahl-Slot = Artikel ODER Gruppen-Taste (⚙ direkt aus dem Kassenschirm); `artikel_gruppen.an_kasse_waehlbar`/`standard_steuer_prozent`; Export + Kassenabschluss buchen auf die gewählte Gruppe, echte Artikel ohne Gruppe → Hinweis statt still 4040. Klicktest ✅. **Entscheidung:** keine Kommamengen, Stück-Prinzip bleibt (Auftrag/Rechnung/Gutschrift-Mengen sind INT).
- **Papier-Messe** (Punkt 2, Migration 202): zweite Messe-Variante neben der elektronischen Offline-Kasse — Strichliste drucken, Rückkehr mit verkauft/zurück (Schwund automatisch), händische Belege einzeln nacherfassen (signierte Bons, Gruppe + Betrag, Export auf Belegdatum), Messe-Abschluss-Blatt. Kein Messe-Auftrag (wäre doppelter Umsatz). `rueckkehr_am` sperrt doppeltes Zurückbuchen (beide Varianten). **Klicktest offen → nächste Session als Erstes.**
- Später vorgemerkt: browserbasierte Sunmi-V2-Messekasse (Vorbild pluson.at, nur Liste laden, offline-fähig, kein Re-Import).

## Update 2026-10-07: Belege + Abschluss-Umbau (Teilrechnungen, Zahlbeleg, Rechnungskorrektur)

Details siehe `.claude/memory/project_belege_abschluss.md`. Migrationen 195–200.
- **Umsatz nur aus Belegen** (Rechnung, Rechnungskorrektur, Bon, Gutschein) — Aufträge sind nur noch "erwarteter Umsatz". KG → Soll-Versteuerung, Buchhaltungsexport bucht Rechnungen am Rechnungsdatum gegen den Debitor.
- **Teilrechnung pro Lieferung** am Packplatz (nur Versendetes, Ausständiges angeführt, eigene Mail), gemeinsamer Zähler `menge_verrechnet` für Rechnung + Bon (nie beides für dieselbe Ware).
- **`AuftragAbschluss`** = einzige Stelle für `abgeschlossen`/`retoure_offen` (voll geliefert + belegt + bezahlt/erstattet).
- **Zahlbeleg an der Kasse** (block `zahlung`, 0 %, RKSV) für offene Rechnungen + Rückzahlungen; erscheint im Rechnungs-Nachdruck.
- **"Gutschrift" → Rechnungskorrektur / Stornorechnung** mit Minusbeträgen und Bezug auf Originalrechnung/Bon (Nummernkreis GS bleibt).
- Belege-Spalte + Offene-Werte-Kacheln in Auftragsliste/Dashboard/Zahlungs-Kontrolle, Versandart ändern (Abholung ↔ Versand), Rückerstattung buchen, manuelle Aufträge nur noch mit Kunde (Debitor).

**Für nächste Session vorgemerkt** (siehe `.claude/memory/project_kasse_naechste_punkte.md`, der Reihe nach besprechen): Schnellwahl/Divers → Artikelgruppe, Offline-Kasse neu denken (vorbereiteter Auftrag), Signatur-Kasse K3 darf nicht als K1 laufen.

## What's Implemented (Stand 2026-07-22, Session 31)

Gratis-Shop-Theme-Basis (WordPress-Konfiguration, kein ERP-Code) + vier Ausbaustufen des Shop-Sync-Moduls. Details siehe `.claude/memory/project_shop_theme.md` und `.claude/memory/project_shop_sync.md`.

### Gratis-Theme-Basis für Barbara ✅ FERTIG
Blocksy (kostenlose Basis) + Elementor Free + Max Mega Menu + WooCommerce Germanized, gegen `indra-design.at` gebaut und verifiziert: Grundpreis-Anzeige läuft (Germanized-PRO würde nur die Auto-Berechnung sparen — ERP kennt den Grundpreis eh schon, Sync-Automatisierung als Nice-to-have vorgemerkt), Mega-Menü mit echten synced Kategorien, Startseite mit Bild-Karussell + drei Produkt-Rastern (Neuheiten/Sonderangebote/Bestseller via native WC-Shortcodes), Footer mit Rechtstexten. Nebenbei gefunden: Germanized-"Produktsicherheit"-Felder (Hersteller/Sicherheitshinweise/Dokumente) könnten das offene GPSR-Thema lösen — noch nicht verdrahtet, eigenes Thema.

### Kategorie-Beschreibung ✅ FERTIG
Migration 148 (`kategorien.beschreibung`) — neues Feld nur für die WooCommerce-Kategorieseite, taucht im ERP selbst nirgends auf (Modal-Hinweis "Wird nur im Online-Shop angezeigt").

### `cron/shop_sync.php` ✅ FERTIG
Erster echter Auslöser (bisher nur manuell per Testskript). Beide Richtungen pro Shop, je eigenes try/catch. Lauf-Zusammenfassung landet jetzt als `info`/`warn`-Eintrag im Logger (nur bei tatsächlicher Aktivität, kein Leerlauf-Spam alle 15 Min).

### Kategorie-Umbenennung/Update-Sync ✅ FERTIG
Migration 149 (`kategorien.aktualisiert_am`, `kategorie_shops.synced_at`). **Echter Fund beim Testen:** der Kategorie-Sync lief bisher nur "mitgeschleppt" innerhalb der Artikel-Fälligkeits-Schleife — eine reine Beschreibungsänderung ohne gerade fälligen Artikel wäre nie nachgezogen worden. Neue eigenständige `findFaelligeKategorien()`-Prüfung behebt das.

### FTP-Bulk-Bild-Erstbefüllung ✅ FERTIG
Für den späteren Erstimport (tausende Artikel, Byte-Upload über die VPN-Leitung wäre viel zu langsam): Jacky kopiert `uploads/artikel/` per FTP direkt auf den WordPress-Server, `ShopSyncService::erstbefuellungBilderPerUrl()` verknüpft die Bilder dann per `images:[{src:URL}]` — WooCommerce sideloaded von der eigenen Domain, kein Byte-Transfer über unsere Leitung. Echte ID-Cursor-Pagination (kein LIMIT/OFFSET-Hängenbleiben bei tausenden Artikeln). Neues `scripts/`-Verzeichnis, CLI-Tool `erstbefuellung_bilder.php`.

### Bulk-Import-Sperre ✅ FERTIG
Migration 150 (`shops.bulk_import_aktiv`) — analog zu JTLs "Komplettabgleich nur bei ausgeschaltetem Standard-Worker". Verhindert Race Condition zwischen dem laufenden 15-Minuten-Cron und einem manuellen Bulk-Import. Sperre wird vom Bulk-Skript selbst gesetzt/freigegeben (try/finally), Cron überspringt gesperrte Shops komplett.

### Versionssprung + Live-Deploy ✅ FERTIG (noch am selben Tag nachgeholt)
Jacky war schon per AnyDesk am Live-Server. `erp/VERSION` → 0.4.0(beta), Migrationen 142-150 + kompletter Shop-Sync-Code deployed. **Echter Lücken-Fund:** WordPress-Zugangsdaten (`wp_username`/`wp_app_password`) hatten nie ein Formularfeld in Einstellungen → Kanäle — nachgezogen (`public/einstellungen/index.php`+`speichern.php`). Verbindung von Live aus bestätigt (eigenes Test-Skript, da `0/0` beim Cron-Lauf nicht automatisch "Verbindung ok" bedeutet — `findFaelligeArtikel()` liefert leer, solange kein Artikel zugewiesen ist).

### Hersteller-GPSR-Kontaktbeschreibung ✅ FERTIG
Migration 151 (`hersteller_shops.synced_at`), `WooCommerceClient::aktualisiereAttributTerm()`. Hersteller-Attribut-Term bekommt jetzt eine GPSR-Kontaktbeschreibung (Art. 19 EU GPSR) aus den bestehenden Hersteller-Feldern, "Verantwortliche Person"-Block nur bei Nicht-EU-Herstellern mit REO-Daten (über die schon bestehende `HerstellerService::istEuLand()`, keine zweite EU-Prüfung eingeführt). Eigenständige `findFaelligeHersteller()`-Prüfung wie bei Kategorien. **Echter Fund:** `<p>`/`<br>` überleben nicht in der Term-Beschreibung, nur `<strong>` + echte Zeilenumbrüche.

**🔍 Wichtig für nächste Session, ALS ERSTES:** Separater WP-Menüpunkt "Produkte → Hersteller" entdeckt (nicht das Attribut!) mit eigenen Feldern "Herstelleradresse"/"Verantwortliche Person (EU)", vermutlich von Germanized selbst — könnte die eigentlich vorgesehene, strukturierte GPSR-Lösung sein. Noch nicht geprüft. Siehe `.claude/memory/project_hersteller_shop_filter.md`.

## What's Implemented (Stand 2026-07-21, Session 30)

Komplette Kern-Kette der Online-Shop-Anbindung (Phasen 1-4) fertiggestellt, dazu ein Kanal-Anzeige-Fix und die Theme-Recherche. Volle Details siehe `.claude/memory/project_shop_sync.md`.

### Vater/Kind-Variationssync (Variable Products) ✅ FERTIG
Migration 143 (`varianten_achsen_shops`, `varianten_achse_werte_shops`). Achsen → globale WC-Attribute, Achsenwerte → Terms, Vater → `type=variable`, Kind → Variation (eigener Endpoint, `option` statt `options`, `image` statt `images`). `freitext`/`pflichtfreitext`-Achsen bewusst nicht als Variations-Attribut gesynct (WC braucht abzählbare Werte).

### Hersteller-Filter als WC-Produktattribut ✅ FERTIG
Ein globales "Hersteller"-Attribut (`has_archives=true`), unabhängig vom bestehenden Hersteller-Kategorie-Ast (bleibt als reine Vor-Filter-Gruppierung bestehen). Migration 144+145 (`hersteller_shops`).

### Bilder-Sync (Vater + Kind) ✅ FERTIG
`artikel_bilder_shops` (existierte seit Migration 045, war ungenutzt) jetzt befüllt. Direkter Byte-Upload in die WP-Mediathek (`/wp/v2/media`, NICHT `/wc/v3`) über ein WordPress-Application-Password (Migration 146, `shops.wp_username`/`wp_app_password`) — unser ERP hat keinen öffentlichen Endpunkt, WooCommerce kann Bild-URLs bei uns nicht selbst abholen.

### Phase 2: Bestand/Lagerstand ✅ FERTIG
Verfügbar = Summe `lagerbestand` aus eigenen, nicht-Messe-Lagern minus offene Reservierungen. `ueberverkauf_erlaubt` → WC `backorders`. Kein Bestandsfeld bei `artikel_typen.hat_lagerstand=0` (Downloads).

### Phase 3: Bestellungen aus WooCommerce (Polling) ✅ FERTIG
Migration 147 (`shops.bestellungen_letzter_sync`). **Bewusst kein Webhook** — ERP hat keinen öffentlichen Endpunkt (VPN-only), WooCommerce könnte uns nicht per Push erreichen. Reines Polling (`modified_after`), wie JTLs eigener Connector-Worker. Neue Klasse `ShopBestellungSyncService`. Preise 1:1 aus WC-Line-Items übernommen (nicht neu berechnet — Bestellzeitpunkt-Preis muss eingefroren bleiben). Idempotent über `auftraege.shop_id`+`kanal_auftrag_id`.

### Phase 4 (eingegrenzt): Bestellungen mit echten Kunden verknüpfen ✅ FERTIG
`ermittleOderErstelleKunde()`: 1) `kunden_shops.external_id` 2) `email_hash`-Match 3) neu anlegen (`KundenService::anlegen()`, bereits vorhandener Duplikat-Check). Volles Kunden-Merge-Szenario (ERP→Shop-Account-Push, DSGVO-Löschsync, Fuzzy-Merge-Queue) bewusst zurückgestellt.

### 🔴 Wiederkehrender Bug fünfmal gefunden (Cron/CLI ohne Session)
`$_SESSION['benutzer']['id']` direkt gelesen, crasht ohne aktive Session — diesmal in `AuftragService::anlegen()`/`statusAktualisieren()` (inkl. eines dritten, versteckten `Logger::log()`-Aufrufs, der erst beim echten End-to-End-Test auffiel) und `KundenService::anlegen()`. Alle bekommen jetzt einen optionalen `erstelltVon`/`benutzerId`-Parameter, Default bleibt `$_SESSION` für bestehende Aufrufer unverändert.

### Kanal-Anzeige in Auftragsliste ✅ FERTIG
WooCommerce-Bestellungen zeigen jetzt den echten Shop-Namen (z.B. "MEALANA KG") statt generisch "WooCommerce" — `AuftragRepository::findAll()`/`findById()` joinen `shops`. Kanal-Filter hat jetzt einen Eintrag pro Shop (`shop:<id>`-Syntax).

### Theme-Recherche (WoodMart vs. Blocksy Pro) — Kauf pausiert
Wichtiger Fund: ThemeForest-Lizenzen (WoodMart/Flatsome) gelten pro Live-Domain — bei 3 MeaLana-Shops also 3 Lizenzen, nicht eine. Blocksy Pro Lifetime deckt 10 Seiten für 299€ netto ab. Jacky bespricht das Budget zuerst mit Barbara, kein Kauf/Code bis dahin. Details: `.claude/memory/project_shop_theme.md`.

## What's Implemented (Stand 2026-07-20, Session 29)

**Hinweis:** Zwischen Session 28 (2026-07-09) und dieser Session lagen mehrere weitere Arbeitstage (u.a. RKSV-Hardwaretest, Packplatz-Teillieferung, Logger-UI, Live-DB-Update, Buchhaltung/Inventur/Rechte&Rollen fertiggestellt) — dort nicht in CLAUDE.md nachgetragen, voller Stand im Memory-System (`.claude/memory/`, Start immer bei `MEMORY.md`).

### Online-Shop-Anbindung Phase 1 ✅ KOMPLETT FERTIG
Sync-Logik (Artikel + Kategorien) live gegen echten WooCommerce-Testshop (`indra-design.at`) verifiziert. Details siehe `.claude/memory/project_shop_sync.md`.
- **Kanal-Chips im Artikel-Formular** (`artikel/detail.php`): "Im Shop ▼"-Dropdown, Toggle per `artikel/kanal_ajax.php` → `ShopSyncRepository::upsertZuweisung()`
- **Vater/Kind-Gating**: Kind kann nur effektiv aktiv sein wenn der Vater es im selben Shop auch ist — berechnet zur Laufzeit (`eigener_status AND vater_status`), kein kaskadierendes Überschreiben. `ShopSyncRepository::findKanalStatusFuerArtikel()`
- **Artikelliste**: Kanal-Chips-Spalte + Massenaktion "Kanal zuweisen" + aktivierter Kanal-Filter (waren vorher Platzhalter/disabled)
- **Kategorie-Sync**: `ShopSyncService` legt vor jedem Artikel-Push den vollen Kategorie-Pfad (Wurzel→Blatt) in WooCommerce an (`kategorie_shops.externe_kategorie_id`), idempotent
- **Kanal-Chips im Sidebar-Kategoriebaum**: rekursiv berechnet (nicht manuell gepflegt) — Elternkategorien erben Chips von Kindkategorien, `shell_top.php`

### Design-Entscheidungen (noch nicht umgesetzt)
- **Hersteller-Filter im Shop**: soll als WooCommerce-Produktattribut umgesetzt werden (nicht über den bestehenden Hersteller-Kategorie-Ast), weil ein Hersteller mehrere Produktkategorien bedienen kann. Siehe `.claude/memory/project_hersteller_shop_filter.md`
- **GPSR-Herstellerangaben-Pflicht** (Name+Adresse auf Produktseite) erkannt — `hersteller`-Tabelle hat die nötigen Felder inkl. `reo_*` (Responsible Economic Operator) bereits, aber noch nicht in den Sync verdrahtet. Umsetzung bewusst zurückgestellt bis Jacky Rechts-Detailantworten hat
- **Shop-Theme/UX**: WooCommerce-Theme an mealana.at-Look anpassen — bewusst zurückgestellt bis der komplette technische Sync-Teil fertig ist, siehe `.claude/memory/project_shop_theme.md`

**Für nächste Session vorgemerkt (Jacky, 2026-07-20):**
- Vater/Kind-Artikel Variable-Products-Sync (Achsen→WooCommerce-Attribute/Variations-Mapping)
- Kategorie/Merkmal/Hersteller-Sync weiterbauen (Merkmal→WC-Attribut ist unabhängig von Vater/Kind machbar, siehe Notiz oben)

## What's Implemented (Stand 2026-07-09, Session 28)

Zwei große Themenblöcke: Baseline-Neuschnitt inkl. eines live auf 192.168.178.222 gefundenen Rollen-Bugs, danach eine Reihe kleinerer offener Baustellen aus dem Backlog abgearbeitet.

### Baseline-Neuschnitt + Live-Rollen-Bug ✅ FERTIG
`erp/database/baseline_schema.sql` neu geschnitten (Stand Migration 123): enthält jetzt neben der Struktur auch die universellen System-Stammdaten (Rollen/Rechte, Artikeltypen, Einheiten, Steuerklassen, Länder, Zahlungsbedingungen, Versandklassen) + fixe Seeds (Jarvis, Diverses-Artikel, Laufkunde, Hauptkanal-Shop) mit niedrigen IDs. 9 überholte Seed-Migrationen gelöscht. `erp/VERSION` → 0.2.0(beta). **Kernfund:** Der alte Baseline+Bootstrap-Weg übersprang bei echten Neuinstallationen sämtliche Stammdaten-Migrationen stillschweigend — das hatte auf der Live-Umgebung (Stand Migration 105) real zugeschlagen: Rollen/Berechtigungen waren nie geseedet, Jackys eigener Login hatte keine Rolle. Korrektur-Skript gebaut, getestet, auf Live eingespielt — Live jetzt auf Migrationsstand 123. Details in Memory `project_installationsanleitung`.

### Nebenfunde beim Baseline-Update
- `AuftragRepository`: Auftrags-/Rechnungsnummern hatten keine Selbstheilung wie die anderen Dokumenttypen — hätte beim Jahreswechsel 2027 auch live zugeschlagen. Gefixt.
- Git-Historie enthielt 7 echte Kassenbon-/Picklisten-PDFs (vor der `.gitignore`-Regel committet) — mit Jackys OK per `git filter-branch` bereinigt + force-gepusht (Repo ist privat).

### Kunden-Übersicht-Card ✅ FERTIG
`kunden/detail.php`: neue Card zwischen Header und Tabs — Bestellanzahl, letzte Bestellung, Ø Warenkorb, Umsatz gesamt, Retouren (stornierte Aufträge fließen nicht ein).

### Vier Kleinbaustellen abgearbeitet ✅ FERTIG
- **Partner-Modul PDO-Bug** (präventiv, war nie aktiv ausgelöst): `insert()`/`update()` auf `array_intersect_key()` umgestellt, gleiches Muster wie Hersteller/Lager.
- **Spalten-Picker**: `merkmale`-Platzhalter aktiviert (Merkmale-Modul war schon fertig, nur die Spalte nicht verdrahtet).
- **Manueller Auftrags-Storno**: verschickt jetzt automatisch eine Kundenmail (neues Template `auftrag_storniert.html.twig`), E2E getestet.
- **Packplatz EAN-Nacherfassen**: Doppelklick beim Picken öffnet Overlay, nutzt den bestehenden Wareneingang-Endpoint. **Dabei gefundener Bug:** `packplatz/shell_top.php` setzte nie `window.BASE_PATH` — hat vermutlich die Chargen-Auswahl beim Picken seit jeher lahmgelegt (stiller Fallback auf ungetrackte Buchung). Gefixt, Jacky testet beim nächsten chargenpflichtigen Artikel.
- **Nummernkreise-Verwaltung**: neuer Tab in Einstellungen, Dokument-Nummernkreise editierbar, Kassenbon-Nummernkreise informativ.

Dabei zwei veraltete Memory-Einträge korrigiert (Lager-Verwaltungs-UI und Picklisten-Manager waren beide längst fertig, standen aber noch als offen).

### Kassenbon-PDF-Rand-Bug ✅ BEHOBEN
A4-Kassenbon-PDF im Mail-Anhang hatte keine Ränder (Inhalt klebte an den Kanten) — `BonA4Renderer.php` nutzte `@page`-Margin statt Body-Padding, Dompdf wendet Ersteres beim PDF-Export unzuverlässig an. Auf Body-Padding umgestellt (wie im funktionierenden Rechnungs-Template), mit echtem PDF getestet und von Jacky bestätigt.

**Für nächste Session vorgemerkt:**
- Bestellungen an Lieferant (PDF/Mail) — eigenes Thema, noch zu besprechen
- Chargen-Auswahl beim Packplatz-Picken real mit chargenpflichtigem Artikel testen (Fix noch nicht live verifiziert)
- Ggf. History-Bereinigung nochmal prüfen falls irgendwo alte Commit-Hashes referenziert waren

## What's Implemented (Stand 2026-07-09, Session 27)

Arbeitete die komplette "Für nächste Session vorgemerkt"-Liste von Session 26 ab, plus ein groß angelegter, gemeinsam mit dem BFR-Hersteller durchgeführter Ausfalltest, der einen fundamentalen Architektur-Bug in der Offline-Kasse aufdeckte.

### `bfr_url` Offline-Fix + Selbstheilung ✅ FERTIG
`kasse_bon_offline.js` nutzt jetzt `obBfrUrlLokal()` — liest nur den Port aus der konfigurierten (LAN-)`bfr_url` und spricht IMMER `127.0.0.1` an (Offline-Kasse und BFR laufen immer auf demselben Gerät). Für die Online-Kasse: neuer Endpunkt `kasse/ajax_bfr_heilung.php` + `BfrService::heileUrlFuerKasse()` — beim Kasse-Start (`kasse/index.php`) fragt der Browser lokal `127.0.0.1:<port>/state` ab und meldet nur die RN; der Server aktualisiert `bfr_url` bei Übereinstimmung auf die selbst beobachtete IP (`REMOTE_ADDR`, nie vom Client behauptet). Details in Memory `project_rksv_bfr`.

### Drei kleine Kassen-Nachträge ✅ FERTIG
- `docs/installation.md` Abschnitt 13: Netzwerkkassen-Häkchen im BFR-Tool dokumentiert
- Kasse-Name/-Nummer fehlte in `bon.php`s eigenem Header (nicht in `shell_top.php`, das hatte es schon) — ergänzt
- `ArbeitsplatzService::bindeAnKasseBeiBfrAbschluss()`: rohe PDOException bei doppelter Gerätebindung durch klare Fehlermeldung ersetzt

### Freitext-Retour + Packplatz-Rücklagerung + Chargen-Pflicht-Gate ✅ FERTIG
Show-Stopper fürs Live laut Jacky. Migration 121 (`packplatz_ruecklagerungen`) + Migration 122 (`bfr_kommunikation_log`, siehe unten).
- **Kasse** (`bon.php`): neuer Menüpunkt "↩ Freitext-Retour" — Artikelsuche, Menge+Preis, landet als rote Zeile mit ↩-Badge im normalen Warenkorb (negative Menge, `block='retour'`). Bei chargenpflichtigen Artikeln: Charge eintragen ODER "Charge unbekannt" anhaken ist Pflicht (Jackys Nachbesserung: "Chargen finden wieder mal keine Beachtung").
- **`bon_speichern.php`**: legt jetzt bei jeder `block='retour'`-Position (außer beim automatisch zurückbuchenden `abholbereit`-Fall) einen Eintrag in `packplatz_ruecklagerungen` an — mit oder ohne Auftragsbezug.
- **`packplatz/ruecklagerungen.php`** (neu) + Badge auf der Packplatz-Startseite: Liste offener Rücklagerungen, Einbuchen mit Lager+Zustand (neu/gebraucht/beschädigt/defekt), bei chargenpflichtigen Artikeln serverseitig erzwungene Chargen-Eingabe (nicht nur Client-Check).
- CLI-getestet (Transaktion+Rollback): Insert/Find/Einbuchen-Pfad inkl. Chargen-Gate, alles korrekt.
- **Nebenbefund+Fix**: `LagerService::wareneingang()` reichte `benutzer_id` nie an `Logger::log()` durch — crashte beim ersten Aufruf ganz ohne Session (CLI-Test). Gefixt, analog zum alten `cron/mahnwesen.php`-Bug.

### BFR-Rohdaten-Protokoll + gemeinsamer Ausfalltest mit Hersteller ✅ FERTIG
Migration 122: `bfr_kommunikation_log` — `BfrService::httpGet()`/`httpPost()` protokollieren jetzt JEDEN `/state`+`/register`-Aufruf mit exaktem Request/Response/Fehler/Dauer. Neue Seite `kasse/bfr_log.php`. Grund: Jacky machte BFR-Ausfalltests (Karte während Betrieb gezogen), BFR crashte mehrfach, brauchte exakte Daten für den Hersteller.

**Live-Test-Ergebnis:** `/state` antwortete normal (1ms) unmittelbar bevor `/register` komplett unbeantwortet blieb (Timeout, 0 Bytes) — widerspricht der Doku-Zusage "nach erfolgreichem State-Check kommt von /register garantiert eine Antwort". Fehlerbericht an Hersteller geschickt, wartet auf Antwort — der riet zu einem Test mit rein lokalem Zugriff (127.0.0.1, kein Netzwerk-Hop). Dafür `tools/bfr_lokaler_test.html` + `tools/mini_server.ps1` gebaut (eigenständiges PowerShell-Proxy-Tool, kein Server/DB nötig). Test **reproduzierte den Crash 1:1 komplett lokal** (sogar `/state` antwortete danach nicht mehr) — schließt Netzwerk/Hardware als Ursache aus, reiner BFR-Software-Bug beim Kartenverlust. Ergänzungsbericht an Hersteller geschickt, Antwort steht noch aus. Details in Memory `project_rksv_bfr`.

### 🔴 Offline-Kasse CORS-Bug gefunden + gefixt ✅ FERTIG
Beim Bau des lokalen Test-Tools nebenbei entdeckt: **BFR schickt grundsätzlich keine `Access-Control-Allow-Origin`-Header** — ein direkter Browser-`fetch()` (wie `kasse_bon_offline.js` es seit dem ursprünglichen Bau macht) wird deshalb IMMER von CORS blockiert, unabhängig vom Origin. Das war nie in einem echten Browser getestet worden (nur die Logik simuliert) — hätte die Messe-Kasse beim ersten echten Einsatz komplett lahmgelegt.

**Fix:** `erp/public/kasse/bfr_lokal_proxy.ps1` (neu) — PowerShell-Proxy auf festem Port 8788, läuft auf dem Messe-Laptop neben BFR, macht den BFR-Call serverseitig (kein CORS) und reicht die Antwort mit korrekten CORS-Headern zurück. `kasse_bon_offline.js` spricht seither nie mehr direkt mit BFR, immer über `obBfrProxyFetch()` → `http://127.0.0.1:8788/proxy`. Muss vor jedem Messetag manuell gestartet werden (bewusste Entscheidung gegen Autostart — nachvollziehbarer als unsichtbarer Hintergrundprozess). `docs/offline_kasse_anleitung.md` aktualisiert.

### K1-Auftrag-Spiegel: Freitext-Artikel + negative Mengen ✅ FERTIG
`bon_speichern.php`s K1-Split-Filter verlangte bisher `artikel_id` — Divers-Artikel (Freitext-Verkauf ohne Stammdaten, `artikel_id=null`) fielen dadurch komplett aus dem K1-Auftrag-Spiegel raus, wenn sie zusammen mit einem Web-Auftrag-Extra in einem Bon landeten. Fix: gleicher Platzhalter-Mechanismus (Artikel 99-9999) wie in `erstelleBon()` jetzt auch hier angewendet (`KassenService::getDiversArtikelId()` public gemacht).

**Dabei Nebenfund:** `auftrag_positionen.menge` war `INT UNSIGNED`, aber K1-Retour-Zeilen (Kombination Retoure+Extra in einem Bon) brauchen negative Werte. Migration 123: Spalte auf signed `INT` umgestellt (Audit ergab: keine andere Code-Stelle verlässt sich auf `menge > 0`, nur zwei kosmetische Anzeige-Stellen in `auftraege/detail.php` korrigiert, damit eine K1-Retour-Zeile nicht fälschlich grün als "geliefert" erscheint).

### Doku aktualisiert
`docs/handbuch/11_kasse.md` (Freitext-Retour, RKSV-Ausfallhinweis), `docs/handbuch/05_packplatz.md` (Rücklagerungen, veraltete "Intern/Retoure geplant"-Notiz korrigiert), `bedienungsanleitung.php` (beide Kapitel + veraltete RKSV-Phase-2-Warnung korrigiert), `docs/offline_kasse_anleitung.md` (BFR-Lokal-Proxy-Pflicht).

**Für nächste Session vorgemerkt:**
- Herstellerantwort zum BFR-Crash abwarten, ggf. Architektur-Anpassung ableiten
- Offline-Kasse: kompletter Browser-Test mit dem neuen Proxy noch aus (nur Logik/Konzept verifiziert)
- Mehrere Aufträge gleichzeitig in einem Bon — bewusst auf "nice to have" zurückgestuft, wartet weiter auf Barbara
- `bfr_lokal_proxy.ps1` beim nächsten Messe-Einsatz einmal real durchspielen

## What's Implemented (Stand 2026-07-08, Session 26)

### Echter BFR-Hardware-Test ✅ Startbeleg-Registrierung erfolgreich (2026-07-08)
Erste echte Kasse (id=4) mit A-Trust-Demo-Signaturkarte durch den kompletten Ablauf laut `BFR_Installationsanleitung.pdf` registriert (BFR-Tool: Karte testen, Kassen-ID `DEMOvNahtlOS`, Startbeleg erstellt; danach bei uns `kasse_registrierung.php`: `/state` abgerufen, Registrierung abgeschlossen). Arbeitsplatz-Bindung (2026-07-07 gebaut) funktionierte beim ersten echten Durchlauf sofort automatisch.

**Doku-Fund:** Läuft die ERP-Software auf einem anderen Rechner als BFR, muss im BFR-Tool "Zugriff für Netzwerkkassen erlauben" gesetzt sein, sonst nimmt BFR nur `127.0.0.1` an — `docs/installation.md` Abschnitt 13 braucht diesen Nachtrag.

**Vier echte Bugs gefunden + gefixt** (erste `bfr_url` überhaupt live, vorher nie durchlaufene Codepfade):
1. `KassenService::erstelleBon()`: `$steuer`-Array (Steuergruppen für BFR-Signatur) wurde von einer zweiten, gleichnamigen Akkumulator-Variable überschrieben → zwei echte signierte Testbelege gingen mit Steuergruppen=0,00 (nur Gesamtbetrag korrekt) an den BFR raus. Auf einer echten Karte wäre das ein Fall für eine Kassen-ID-Neuregistrierung gewesen. Fix: zweite Variable umbenannt (`$steuerBetrag`).
2. `bon_speichern.php`: `kasse_id` kam trotz gegenteiligem Kommentar aus dem Client-Payload statt aus der server-geprüften Arbeitsplatz-Bindung (`$aktuelleKasseId`). Gefixt.
3. Negativ-Zähler-Sperre (`wuerdeUmsatzzaehlerNegativWerden`) fehlte im Retour-Pfad (existierte nur in `storniereBon()`) — eine kassenübergreifende Retour (bezahlt auf Kasse A, zurückgegeben auf Kasse B) hätte den lokalen Zähler von Kasse B unter Null drücken können, NACH bereits erfolgter Barauszahlung. Fix: gleicher Vorab-Check jetzt auch in `bon_speichern.php`.
4. `zeileMinus()` in `bon.php` löschte eine Auftrags-Warenkorbzeile komplett bei Menge 1→0, statt sie auf 0 zu belassen — verhinderte die vollständige Rückgabe eines Einzelpostens. Gefixt, `zeilePlus()` kann das jetzt bis `original_menge` rückgängig machen.
5. Workflow: `auftragWaehlen()` zeigte bei `versendet`/`abgeschlossen`-Aufträgen den unpassenden "Mitnehmen/nur Zahlung"-Dialog — jetzt übersprungen zugunsten direkter Mengen-Anpassung (Retoure).

Alle Bugs live gegen Kasse 4 verifiziert (3 Test-Bons, 2 sauber storniert, künstlich niedriger Zähler zum Testen der Retour-Sperre).

### Redesign Auftrag-Lade-Flow ✅ FERTIG (gleicher Tag, 2026-07-08 Nachmittag)
Modus (Retoure/Abholung) wird jetzt direkt aus `lieferstatus`+`zahlungsstatus` beim Laden abgeleitet statt hinterher aus der Mengen-Differenz erraten. `versendet`/`teilgeliefert`/`abgeschlossen` → neue "↩ Retoure zu A-xxx"-Sektion (parallel zum normalen Warenkorb, ein gemeinsamer Bon), mit Chargen-Anzeige aus dem Warenausgang. Details + fünf dabei gefundene Bugs (darunter ein **ENUM-Bug in `kassen_bon_positionen.block`, das 'retour' komplett fehlte** — seit Feature-Bau 2026-06-29, Migration 119 behoben) in Memory `project_kasse_bon_design`.

### Extremtest + Doppel-Gutschrift-Sperre ✅ FERTIG (gleicher Tag, Abschluss 2026-07-08)
Jackys eigener Extremtest (zwei Aufträge, Kasse-Retoure + Abholung + ERP-Artikel + Freitext-Artikel kombiniert, danach alle Tabellen kontrolliert) deckte auf: `versendet`+`bezahlt` springt durch eine Auto-Logik im Warenausgang sofort auf `abgeschlossen` (jetzt überall als Retoure-Kandidat mitgezählt), und eine Kasse-Retoure ohne Rückverfolgung zur Original-Position hätte an vier Stellen doppelt gutgeschrieben werden können (Zahlungsverlauf "Offen" trotz Retoure, Teilgutschrift + Vollstorno ignorierten bereits Retourniertes, die Kasse selbst hätte beim zweiten Laden erneut die volle Menge angeboten). Neue Spalte `auftrag_positionen.menge_retourniert` (Migration 120, bewusst getrennt von `menge_geliefert`) an allen vier Stellen durchgesetzt, jeweils mit serverseitiger Prüfung (nicht nur Client-Grenzen). Details in Memory `project_kasse_bon_design`.

**Für nächste Session vorgemerkt** (siehe Memory `project_kasse_bon_design`, `project_kassen_verwaltung`):
- Freitext-Retour für JTL-Altbestand (Rückgaben ohne Auftrag im ERP)
- Packplatz-Benachrichtigung bei Kassen-Retour (offene Warteschlange statt automatischer oder gar keiner Lagerbuchung)
- Mehrere Aufträge gleichzeitig in einem Bon — wartet auf Barbara-Feedback, nicht spekulativ bauen
- Kasse-Name/-Nummer fehlt im Kasse-Header
- `docs/installation.md` Netzwerkkassen-Häkchen nachtragen
- Freitext-Artikel fehlen im K1-Auftrag-Spiegel (K1-Split-Filter verlangt artikel_id) — Bon selbst korrekt, nur interne Spiegelung unvollständig

### Logo + QR-Code-Größe auf Kassen-Belegen ✅ FERTIG (ganz zum Schluss desselben Tages)
QR-Code auf A4 war unscharf/zu klein (25mm bei 100px) → 30mm bei 300px. Firmenlogo fehlte auf beiden Vorlagen komplett — hing an einem nie befüllten, falschen Einstellungs-Schlüssel (`firmen_logo`); jetzt auf den echten, längst funktionierenden `shops.logo_pfad`-Mechanismus umgestellt (wie bei den normalen Web-Auftrags-Dokumenten). Details in Memory `project_kasse_bon_design`.

## What's Implemented (Stand 2026-07-05, Session 25)

### Benutzerverwaltung ✅ FERTIG
- `public/benutzer/liste.php` (Liste + Neu/Bearbeiten-Modal), `BenutzerRepository`/`BenutzerService`/`PasswortResetService` (`src/modules/benutzer/`)
- Passwort-Setzen-Link per Mail (Migration 108: `benutzer_passwort_tokens`, SHA-256-Hash, 24h gültig) ODER Admin setzt direkt — plus öffentliche "Passwort vergessen"-Seite (`passwort_vergessen.php` → `passwort_setzen.php`, verlinkt von `login.php`)
- Reservierter Username `system` (Jarvis) abgelehnt, ein Benutzer = eine Rolle (bewusst vereinfacht)

### Rollen & Rechte-Matrix ✅ FERTIG
- Migration 109: `rollen.rang`, 6 neue Rollen (Assistent/Manager/Kassier/Lager/Packplatz/Praktikant/Readonly), 27 neue Berechtigungen (insgesamt 72)
- `public/rollen/matrix.php` (`src/modules/rollen/`): Checkbox-Matrix, Rang-basierte Bearbeitungssperre (nur echt niedrigerer Rang), `lizenz.verwalten` für jede Rolle fix gesperrt
- Superadmin (Rang ≥ 100) hat `Auth::kann()` immer `true` — Code-Invariante statt Datenabhängigkeit

### Lagerverwaltung (Stammdaten-UI) ✅ FERTIG
- Migration 107, `public/lager/verwaltung*.php`: 3 Karten (Eigen/Partner-Bestand/Händler-Außenlager), `LagerRepository`/`LagerService` erweitert

### Rechteverwaltung: echte Durchsetzung ✅ FERTIG
- **Zentrale Regeltabelle statt 230 Einzel-Checks**: `src/core/Zugriffsregeln.php` — Array `[Verzeichnis][Datei] => Berechtigung`. `Auth::pruefeSeite()` (in `Auth.php`) schlägt dort bei jedem Seitenaufruf nach (aus `auth_check.php` aufgerufen, direkt nach `Auth::check()`). Kein Eintrag → kein Block (nur Login-Pflicht wie bisher)
- Zwei Antwortformen: normale Seiten → Redirect auf neue `zugriff_verweigert.php`; AJAX-Endpunkte (83 identifiziert) → `{erfolg:false, fehler:"..."}` passend zur bestehenden JS-Konvention
- `dashboard.php` leitet bei fehlendem `dashboard.zugriff` über `Auth::startseiteFuerBenutzer()` aufs erste erlaubte Modul um statt eine Fehlerseite zu zeigen
- Live getestet (curl gegen echten Apache): Fake-Superadmin kommt überall durch, eingeschränkte Testrolle nur dort wo erlaubt

### Manager-Override per PIN ✅ FERTIG
- Migration 110: `benutzer.manager_pin_hash` (bcrypt). `Auth::pruefeManagerPin()` sucht ohne Benutzername über alle Manager+ (Rang ≥ 70) mit gesetztem PIN
- PIN wird self-service in `benutzer/profil.php` gesetzt (nur für Manager+ sichtbar)
- **Kasse-Auszahlung** (`bon_speichern.php`, Retour eines bezahlten Web-Auftrags): Popup in `bon.php` (`ov-manager-pin`), Prüfung läuft vor jeder Buchung
- **Packplatz-Gutschrift** (`packplatz/retoure/speichern.php`): PIN-Feld direkt im Formular (`detail.php`), nur sichtbar ohne `packplatz.gutschrift`-Recht
- Beide loggen `manager_override` (Auslöser + freigebender Manager). Offline-Kasse bewusst nicht betroffen — hat keinen Kundenbezug/keine Retouren, der Pfad wird dort nie erreicht

### 🔴 Kritischer Bugfix: cron/mahnwesen.php lief noch nie fehlerfrei durch
- Drei Schema-Drift-Bugs seit dem Kundendatenbank-Verschlüsselungs-Umbau: `a.auftragsnummer` (richtig: `auftrag_nr`), `LEFT JOIN kunden k` auf inzwischen verschlüsselte `email`-Spalte, `INSERT INTO auftrag_status_log` (richtig: `auftrag_statuslog`, andere Spalten, jetzt über `AuftragRepository::logStatus()`)
- Migration 111: `mahnungen.typ` ENUM um `'hinweis'` ergänzt (fehlte für den Rechnung-30-Tage-Zweig); `'teilbezahlt'` fehlte im WHERE-Filter
- Getestet mit isoliertem, danach vollständig gelöschtem Test-Auftrag (künstlich 15 dann 31 Tage alt) — Erinnerungs- und Storno-Zweig laufen jetzt durch
- **Separater Kasse-Bug**: `bon_speichern.php` verglich `$auftragAnteil` (nur die aktuelle Transaktion) statt der kumulierten `auftrag_zahlungen`-Summe gegen `bruttobetrag` → Aufträge blieben bei Rundungsdifferenzen dauerhaft auf 'teilbezahlt' stehen. Fix analog zu `AuftragService::bucheZahlung()`, ein betroffener Dev-Auftrag korrigiert
- **Dashboard-Widget "Offene Kundenrechnungen"**: zeigte Tage-bis-Fälligkeit (bis zu 14 Tage lang `<1` bei jungen Vorkasse-Aufträgen) statt echtem Bestellalter — jetzt dieselbe Kennzahl wie im Cron, plus Filter gegen bereits ausgeglichene Salden

## What's Implemented (Stand 2026-07-04, Session 24)

### A4-Rechnungsdruck komplett ✅ (2026-07-04)
- **`src/modules/kasse/BonA4Renderer.php`** (neu): HTML/CSS-Aufbau aus `bon_a4.php` extrahiert in `render(int $bonId, bool $fuerPdf = false)` — `fuerPdf=true` unterdrückt die Druck/Schließen-Buttonleiste
- `kasse/bon_a4.php`: jetzt dünner Wrapper um `BonA4Renderer::render()`
- `kasse/bon_speichern.php`: Mailanhang (Abholbestätigung) nutzt jetzt die A4-Rechnung statt eines eigenen inline gebauten 68mm-Thermobon-PDFs; Dompdf-Papierformat auf A4 Hochformat umgestellt
- `kasse/bon_journal.php`: "A4"-Button neben dem bestehenden 🖨-Button für Verkauf/Storno-Zeilen (Nachdruck älterer Bons, vorher nur direkt nach Erstellung erreichbar)
- `auftraege/detail.php`: bei Kassen-Aufträgen zusätzlich "Als A4 drucken" neben "Kassenbon drucken"

### Rechnung-Mail: Zahlungsstatus korrekt anzeigen ✅ (2026-07-04)
- `templates/mails/rechnung_mail.html.twig`: 3 Zustände (`bezahlt` → Dank + Zahlungsübersicht, `teilbezahlt` → Teilzahlungen + Restbetrag, sonst → ursprünglicher "bitte zahlen"-Text) statt immer denselben Zahlungshinweis
- `packplatz/warenausgang/abschliessen.php` (Auto-Mail) + `auftraege/dokument_erstellen.php` (manueller Versand): beide ermitteln jetzt `zahlungsstatus`/`bezahlt_gesamt`/`offener_betrag` über `AuftragRepository::findZahlungen()` und übergeben sie ans Template

### Offline-Kasse (Messe) ✅ FERTIG — bereit für BFR-Hardware-Test (2026-07-04)
Kompletter Workflow: **Vorbereitung → Offline-Verkauf → Rückkehr**, nicht nur der Kassen-Client allein.
- `kasse/messe_vorbereiten.php` + `js/kasse_messe_vorbereiten.js`: Artikel scannen/suchen, Ziel-Kasse + Ziel-Lager + **Quell-Lager wählen** (war anfangs hart auf Lager 1 codiert — echter Bug, da mehrere Quelllager existieren können), bei chargenpflichtigen Artikeln echte Chargen-Auswahl mit +/−-Stepper (live "verfügbar"/"im Warenkorb", keine Übermengen möglich)
- `kasse/bon_offline.php` + `js/kasse_bon_offline.js` + `kasse/sw_bon_offline.js`: der eigentliche Offline-Client. **Überlebt Browser-Absturz/Neustart ganz ohne Serververbindung** (Service Worker cached die App-Hülle, IndexedDB hält Artikel/Chargen/noch nicht hochgeladene Bons) — Sync-Daten müssen nur einmalig online geladen werden. Freier Artikel (Divers-Platzhalter), Textsuche ab 2 Zeichen, echte Chargen-Auswahl (keine Freitext-Chargen!), BFR-Signierung direkt per `fetch()` vom Browser
- `kasse/messe_rueckkehr.php` + `js/kasse_messe_rueckkehr.js`: Rückbuchung pro Charge (Rückgabe/Schwund), danach retroaktiver Z-Bon pro Messetag möglich (Datumsfeld in `kassensturz.php`, leer = heute)
- `src/modules/kasse/MesseSyncService.php`: Chargen-Tracking durchgängig (`kassen_messe_umbuchungen.charge`, Migration 106), `preSyncExportieren()` liefert `bon_nr_zaehler`/`divers_artikel_id`/`chargen` an den Offline-Client
- **Korrekturrunde nach Praxis-Feedback**: ursprüngliche Version verlangte durchgehend geöffneten Browser-Tab (unbrauchbar bei mehrtägigen Messen) und erlaubte Freitext-Chargen beim Umbuchen (hätte Lagerstände korrumpiert) — beides überarbeitet, siehe [[project_kassen_verwaltung]]
- `docs/offline_kasse_anleitung.md`: vollständige Anleitung inkl. Feature-Vergleich online/offline und bekannte Lücken

### Bugfixes beim ersten echten Browser-Test gefunden (2026-07-04)
- **`kasse/shell_top.php` fehlte `window.BASE_PATH`**: beim gestrigen BASE_PATH-Umbau übersehen (nur die allgemeine `includes/shell_top.php` hatte es bekommen) — Kasse-Seiten mit externem JS (Messe-Vorbereitung/-Rückkehr) bauten dadurch kaputte URLs (`.../undefined/kasse/...`)
- **`ajax_messe.php` rief `Auth::requireLogin()`/`Auth::getUserId()`** — beide Methoden existieren nicht in der `Auth`-Klasse (Konvention im Projekt: `require auth_check.php` + `$_SESSION['benutzer']['id']`). Verursachte einen PHP-Fatal-Error → HTML statt JSON → "Netzwerkfehler" im Frontend
- **`MesseSyncService::umbuchungZurMesse()` legte bei jedem Klick ein neues Sync-Paket an** — jetzt wird ein offenes ("vorbereitet") Paket pro Kasse+Lager-Kombination wiederverwendet, gleiche Artikel+Charge werden addiert statt dupliziert
- **Artikel-Lagerbestand ohne Chargen-Zuordnung war unsichtbar**: `LagerRepository::findBestandChargeProLager()` filterte Zeilen mit `charge IS NULL` komplett aus der Chargen-Liste, zählte sie aber in der Gesamtsumme mit — führte zu "Gesamt: 3, aber nur 2 in Chargen auffindbar". Jetzt sichtbar (rot, "— ohne Charge —") bei chargenpflichtigen Artikeln; zusätzlich werden Chargen mit Bestand 0 komplett ausgeblendet (sonst sammeln sich bei guten Sellern nach Jahren viele längst leere Chargen an)
- **Bewegungslog-Chargen-Filter** (`artikel/detail.php`, Tab Lager): Dropdown mit allen historischen Chargen eines Artikels — Auswahl lädt per AJAX (`artikel/bewegungslog_ajax.php`) die vollständige Bewegungshistorie dieser einen Charge (EK bis letzter Verkauf) ohne die sonst übliche 10er-Anzeigegrenze

## What's Implemented (Stand 2026-07-03, Session 23)

### Root-Pfad konfigurierbar + Versionsnummer ✅ (2026-07-03)
- **`erp/config/bootstrap.php`** (neu): definiert `BASE_PATH` (aus `$_SERVER['SCRIPT_NAME']`, erster Pfadteil — passt sich automatisch an, egal wie der Installationsordner heißt) und `APP_VERSION` (aus neuer Datei `erp/VERSION`, aktuell `0.1.0`). Eingebunden in `auth_check.php`, `login.php`, `index.php` — deckt praktisch jede Seite ab.
- `window.BASE_PATH` einmal in `shell_top.php` gesetzt, alle `.js`-Dateien nutzen das statt hartem `/mealana/`.
- Alle 449 hartcodierten `/mealana/`-Stellen in 122 Dateien ersetzt (PHP-Tokenizer-Script für den Großteil, ~19 Heredoc-Sonderfälle mit `{$basePath}`-Interpolation von Hand, JS-Dateien über einen zeichenweisen Quote-Parser).
- `APP_VERSION` wird in der Statusbar (`shell_bottom.php`) sowie im Footer von `kasse/index.php` und `packplatz/index.php` angezeigt.

### NAHTLOS-Branding ✅ (2026-07-03)
- Barbara hat ein eigenes Software-Logo designt (Nadel/Kleeblatt-Icon + Wortmarke "NahtlOS" + Tagline). Entscheidung: NAHTLOS ersetzt komplett das bisherige Kunden-/Shop-Logo im Header (wie JTL/Shopware ihre eigene Marke zeigen, nicht die des Kunden) — spart die "Logo pro Installation konfigurierbar machen"-Aufgabe aus der Weitergabe-Liste komplett ein.
- `erp/public/img/nahtlos.png` (Vollversion mit Untertitel „ERP für Wolle, Stoff & Handarbeit“) + `nahtlos_ohne_untertitel.png` (klein: Kasse, Packplatz) + `nahtlos_icon.png` (per PHP-GD rausgeschnittenes Icon ohne Schriftzug, für den knappen Nav-Header)
- Header (`shell_top.php`): nur das Icon, gleiche Größe wie vorheriges Logo (36px)
- Vollversion prominent auf Login, Start-Seite, Kasse-Auswahl (`kasse/index.php`), Packplatz-Auswahl (`packplatz/index.php`) — auf dunklen Hintergründen in einer weißen Karte (PNG hat keinen Alpha-Kanal)

### Bugfixes Kasse/Packplatz (2026-07-03)
- **`ajax_parken.php`**: las `$_SESSION['user_id']` (existiert nicht) statt `$_SESSION['benutzer']['id']` — `kassierer_id` beim Bon-Parken war immer NULL
- **Teillieferung-Status**: `packplatz/warenausgang/abschliessen.php` prüft jetzt nach jeder Buchung ob wirklich noch offene Positionen übrig sind, statt blind der vom Formular übergebenen Teillieferung-Markierung zu vertrauen — verhindert dass Aufträge fälschlich auf `teilgeliefert` hängen bleiben
- **Picklisten schlossen nie, wenn über "Auftrag direkt verpacken" statt über die Pickliste selbst abgeschlossen** (`scan.php` erkennt die zugehörige Pickliste jetzt automatisch; `warenausgang/index.php` blendet Aufträge die schon auf einer Pickliste stehen aus der Direktauswahl aus). Einmalige Datenbereinigung: 15 bereits betroffene Picklisten auf `abgeschlossen` gesetzt.

### Rechte & Rollen / Kleinunternehmer — Ist-Stand richtiggestellt (kein Code, nur Klarheit)
- Rechte & Rollen: DB-Tabellen existieren (3 Rollen, ~40 Berechtigungen), aber `Auth::kann()` wird im gesamten Code nur an einer einzigen (deaktivierten) Stelle geprüft — **keine tatsächliche Zugriffssteuerung** auf Artikel/Lager/etc. Die von Jacky vorgesehene Gruppen-Logik (Pool an Berechtigungen, Admin weist zu, Superadmin schaltet Admins frei) ist komplett ungebaut.
- Kleinunternehmer-Modus: "Kein Steuerausweis auf Rechnungen" funktioniert (DokumentService + Twig-Template), "EK brutto verbuchen"/Lagerbewertung ist NICHT an den Schalter gekoppelt.

### RKSV/BFR — offene Rückfrage geklärt
Hersteller bestätigt: BFR antwortet immer entweder `RC='OK'` oder gar nicht — der Fall "erreichbar aber aktiv abgelehnt" existiert nicht in der Praxis. Kein Code-Änderungsbedarf, RKSV-Integration bleibt vollständig wie am 2026-07-02 fertiggestellt.

## What's Implemented (Stand 2026-07-03, Session 22)

### Erstes Live-Deployment ✅ (2026-07-03)
- Server-PC (separates Windows-System, 192.168.178.222, läuft daneben auch MS SQL Server Express für den alten JTL-WAWI) neu mit XAMPP (Apache+MariaDB+PHP 8.2) aufgesetzt, Code per `git archive` deployed (siehe `docs/installation.md`)
- **`erp/database/migrate.php`**: Migrations-Runner mit Tracking-Tabelle `schema_migrations` — `run`/`status`/`bootstrap`. Ersetzt manuelles Einspielen aller Migrationsdateien
- **`erp/database/baseline_schema.sql`**: Struktur-only-Dump (kein Daten) als Installationsgrundlage — nötig weil Migrationen 001–003 fehlen und `004`–`104` sich nicht von einer leeren DB weg durchspielen lassen (FK-Fehler ab Migration 006)
- **`erp/database/create_admin.php`**: interaktives CLI-Skript für den ersten Admin-Benutzer (kein manuelles Hash-Basteln mehr). Bewusst **kein** fix eingebauter Superadmin mit gleichem Passwort über alle Installationen (Sicherheitsrisiko, siehe `docs/installation.md` Anhang B)
- **Migration 105**: seedet Jarvis-Systembenutzer automatisch (idempotent, `INSERT IGNORE`, keine feste ID)
- **WireGuard-VPN** produktiv eingerichtet (Server `10.13.13.1`, erster Client `10.13.13.2`) — Remote-Zugriff ohne AnyDesk, Anleitung inkl. "weiteren Client hinzufügen" in `docs/installation.md` Anhang C
- **`.gitattributes`** mit `export-ignore` für `schema_current.sql`, echte Artikelbilder/Logos, `shell-test.php` — `git archive` liefert seither ein sauberes Deployment-Paket ohne Dev-/Produktivdaten
- `docs/installation.md` neu geschrieben — Zielgruppe: eigener Rollout UND spätere Weitergabe an Tester

### Bugfixes, beim ersten echten Live-Test gefunden (2026-07-03)
- **Migration 005**: fehlendes Semikolon brach Multi-Statement-Ausführung
- **`BfrService.php`**: Jarvis-Lookup war hart auf `id=2` codiert, jetzt (wie `LagerService`) per `username='system'`
- **`erp/cron/mahnwesen.php`**: `Logger::log()` ohne Session (Cron-Kontext) crashte an `aktivitaeten.benutzer_id NOT NULL` — Jarvis-ID jetzt explizit übergeben
- **`erp/public/dashboard.php`**: `max(1, ...array_column(...))` warf `TypeError` bei leerem Array (frische Installation ohne Kassenbons) — jetzt `max([1, ...])`
- **`erp/public/index.php`**: fehlte komplett — Apache zeigte Verzeichnisliste statt zum Login weiterzuleiten

### Backup-Strategie — geplant, noch nicht gebaut
- DB täglich, Artikelbilder quartalsweise (Jackys bewusste Entscheidung), `erp/storage/`-PDFs brauchen kein eigenes Backup (aus DB+Templates neu erzeugbar), `encryption.php` getrennt vom DB-Backup aufbewahren
- Speicherort offen — Jacky prüft eigene Proxmox-Infrastruktur (Kandidat: Proxmox Backup Server)

## What's Implemented (Stand 2026-07-02, Session 21)

### RKSV/BFR-Integration ✅ VOLLSTÄNDIG (2026-07-02)
- Migrations 097–104: `laender` (Referenztabelle + EU-Flag), `lieferanten`-Erweiterung (siehe unten), `bfr_nachsignierungs_laeufe`, `bfr_nullbelege`, `kassen_bons` (steuer_a-e, bfr_status, bfr_fehlergrund, signiert_am, nachsignierungs_lauf_id), `kassen` (bfr_url, bfr_umsatzzaehler, bfr_aktiv_seit), `bfr_kassen_registrierungen`
- **`src/modules/kasse/BfrService.php`**: Signierung Verkauf+Storno (`signiereAusstehende`, TN-Reihenfolge strikt eingehalten), Nullbeleg (monatlich automatisch + manuell), Gesamtumsatzzähler-Sperre (Storno vorab abgelehnt statt falsches "ausgefallen"-Signal), Kassen-Registrierung (Protokoll/Backup für FinanzOnline-Meldung, sperrt sich nach Abschluss), `bfr_aktiv_seit`-Stichtag verhindert Nachsignierung historischer/Kassen-ID-fremder Belege
- `KassenService::erstelleBon()`/`storniereBon()`: Steuergruppen-Berechnung + Signierung nach Commit (BFR-Ausfall darf Verkauf nie verhindern)
- `public/kasse/nacherfassung.php` — offene/fehlerhafte Belege + Sammelbeleg-Historie (Nachsignierungsläufe) + Retry
- `public/einstellungen/kasse_registrierung.php` — Kassen-ID/BFR-URL-Verwaltung, sperrt sich nach Abschluss (Hardware-Wechsel = neue Registrierung)
- `cron/bfr_nachsignierung.php` — alle 5 Min: Nullbeleg-Check + Nachsignierung pro Kasse
- `src/core/QrCode.php` (endroid/qr-code) — echter QR-Code live aus `rksv_qr` gerendert, kein Datei-Caching nötig
- X-Bon/Z-Bon sind laut RKSV NICHT signaturpflichtig (reine interne Berichte)

### Lieferanten-Erweiterung ✅ (2026-07-02)
- Migrations 097–099: `laender`-Tabelle (Land-Dropdown statt Freitext), `lieferanten` ALTER (firma, firmenzusatz, ustid, steuerregel-Enum, standard_lieferkosten, iban/bic/bank_name/kontoinhaber)
- `lieferanten_vertreter`: `anrede`-Feld; Vertreter-Anlage als Repeatable-Row im Lieferanten-Neuformular (`public/js/lieferanten_neu.js`)
- Kreditorennummer/DATEV-Zuordnung bewusst NICHT hier — kommt als eigene Liste im Buchhaltungsmodul

### Bugfix: Hersteller-Neuanlage ✅ (2026-07-02)
- `HerstellerService::save()`: verstecktes `id`-Feld aus dem Modal-Formular brach `insert()` (PDO `HY093: number of bound variables`) — mit `unset($data['id'])` behoben
- Systemweit geprüft: `ArtikelRepository` bereits sicher (`array_intersect_key`), `PartnerRepository::insert()` technisch gleiche Schwachstelle aber aktuell nicht ausgelöst (separates Neu-Formular ohne id-Feld)

## What's Implemented (Stand 2026-06-29, Session 19)

### Artikel Module (CRUD Complete)
- List with search + active/inactive filter
- Create with form repopulation on error
- Edit, Soft delete (aktiv = 0)
- Artikel kopieren (kopieren.php + kopieren_speichern.php + ArtikelService::kopiere())
- Price storage (artikel_preise table, standard customer group)
- Detail view mit Tab-Navigation (Stammdaten / Varianten+Kinder / Lager / Lieferanten)
- artikeltyp kommt aus DB (artikel_typen Tabelle, kein ENUM)
- Lieferanten-Tab in detail.php
- Filterung in liste.php (aktiv/inaktiv, Suche)
- **Bulk-Kategorie-Zuweisung** ✅ (2026-06-26): Mehrfachauswahl → Aktion → Modal mit Kategoriebaum → INSERT IGNORE (inkl. Kinder)
- **Fehlbest.-Chip**: nur wenn reserviert > gesamtbestand (nicht mehr bei Bestand=0 ohne Reservierung)
- **artikel_preise JOIN**: Datumsfilter via korrelierter Subquery — aktiver Sonderpreis schlägt Basispreis

### Vater-Kind Vererbung (vollständig — 2026-06-19)
- **erstelleKombinationen()** erbt alle ~25 Felder vom Vater (vorher nur 4)
- **kopiereVaterRelationenZuKindern()** kopiert Kategorien, Merkmale, Lieferanten, Preise zu neu erstellten Kindern
- **propagiereZuKindern()** — ein UPDATE propagiert alle gemeinsamen Felder beim Vater-Update
- **syncKategorienZuKindern()** — Kategorien werden bei saveKategorien() auf alle Kinder synchronisiert
- Nicht propagiert: artikelnummer, name, url_slug, aktiv, ist_auslaufartikel (eigene Logik), zustand

### Varianten-System (vollständig — DB + UI + Generator fertig, aktualisiert 2026-06-26)
- Migrations 022–041 ausgeführt: Achsen, Werte, Kombinationen, abhängige Achsen, Gruppenachse-Flag
- Kind-Artikel (Varianten) werden als artikel-Einträge mit vaterartikel_id gespeichert
- **Achsen-Verwaltung** (public/achsen/) — volles CRUD ✅
- **Achsen zuweisen** (public/artikel/achsen_zuweisen.php + achsen_speichern.php) ✅
  - Baumstruktur: Gruppenachse + eingerückte Sub-Achsen
  - Chip-Input: Werte hinzufügen, ◀▶ sortieren, ↔ zwischen Achsen verschieben, Inline-Bearbeiten
  - Granulare Sperrung: 🔒-Chip für in-use Werte (in Kombinationen verwendet), freie editierbar
  - **Aufpreis/Direktpreis pro Achse** (Migration 074): Toggle [+€][€] neben Achsenname, gilt für alle Werte
  - **sort_order**: wird beim Speichern korrekt persistiert (INSERT + UPDATE)
- **VarKombi-Generator** (in detail.php, Tab "Varianten") ✅
  - Achsen-Hierarchie-bewusst: Sub-Achsen-Werte immer UNION in eine Dimension
  - Kindname = Vatername + Achsenname + Wert (sortierbar in Liste)
  - EAN-Feld im Generator: direkt bei Erstellung eintragbar, wird in artikel_codes gespeichert
  - EAN wird in liste.php (Kind-Zeilen) und detail.php (Varianten-Tab) angezeigt
  - Bereits bestehende Kombis erkannt (nicht doppelt erstellt)
  - Kind-Artikel erben: alle Vater-Felder + Kategorien + Merkmale + Lieferanten + Preise
- AchsenRepository/Service + VariantenRepository/Service ✅
  - VariantenRepository: findWertIdsInUse, deleteWerteExcluding, deleteArtikelAchse
  - VariantenService: granulare speichereAchsenUndWerte, erstelleKombinationen (gibt IDs zurück)

### Lager Module (Functional + Shell-migriert ✅ 2026-06-19)
- Goods receipt with EAN barcode scan support
- Variant search API (variante_suche.php returns JSON)
- Stock UPSERT (create or increase)
- Movement audit log (lager_bewegungen)
- Charge tracking with status
- Charge Nachtrag-Workflow (nachtrag_liste.php + nachtrag_speichern.php)
- Shell-Design: uebersicht.php, wareneingang.php, nachtrag_liste.php alle migriert

### Lieferanten Module (CRUD Complete + Shell-migriert ✅ 2026-06-19)
- Lieferanten CRUD (neu/bearbeiten/löschen/detail)
- Vertreter CRUD pro Lieferant (neu/bearbeiten/löschen)
- Alle Handler als separate speichern.php / aktualisieren.php (kein Inline-POST)
- Shell-Design: liste, detail, neu, bearbeiten, vertreter_neu, vertreter_bearbeiten alle migriert

### Auth & RBAC (vollständig)
- Auth.php, Logger.php, login.php, auth_check.php — fertig
- 3 Rollen: superadmin, admin, mitarbeiter
- Logger::log() mit optionalem ?int $benutzerId — Fallback auf Session, Jarvis-Einträge mit System-User-ID

### Auslaufartikel + Überverkauf (2026-06-11)
- ist_auslaufartikel: Orange Highlighting, Auto-Reaktivierung bei Wareneingang, Vater folgt Kindern
- ueberverkauf_erlaubt: Checkbox in bearbeiten.php + neu.php, blauer Banner in detail.php
- reservierungen-Tabelle (Migration 021): Wird von Shop/Kasse befüllt wenn Bestand ≤ 0

### Aktions-Kategorie Zuweisung ✅ (2026-06-19)
- ⏰ Symbol in Shell-Kategoriebaum (links) UND im Artikel-Kategorie-Modal (orange=aktiv, grau=geplant)
- Modal für Aktionspreiseingabe direkt nach Kategorie-Speichern: zeigt alle betroffenen Aktionen (aktive + geplante), gruppiert pro Aktion, Preise direkt eintragbar via `aktion_preise_speichern.php`
- `KategorieRepository::updateArtikelKategoriezuweisungen` → gibt neue Aktionen zurück
- `AktionenRepository::getExistingPreiseFuerArtikel` → Pre-Fill vorhandener Preise

### Aktions-Kategorie ⏰ 3-Zustände ✅ (2026-06-19)
- `KategorieRepository::findAllMitEltern()`: 3 neue SQL-Spalten via LEFT JOIN auf aktionen_kategorien + aktionen
  - `aktion_aktiv`: gestartet=1 AND CURDATE() BETWEEN gueltig_ab AND gueltig_bis
  - `aktion_zukunft`: gueltig_ab > CURDATE() (kein gestartet-Filter — Entwurf+Zukunft = geplant)
  - `aktion_info`: GROUP_CONCAT(name + Datumsbereich) für Hover-Tooltip
- Rendering in `shell_top.php` + `kategorien_verwalten.php`: aktiv=orange ⏰, geplant=orange ⏰+dimmed, abgelaufen=grau ⏰+dimmed
- **Wichtig:** CSS `color:#aaa` hat keine Wirkung auf Farb-Emojis — `filter:grayscale(1)` verwenden!
- Hover-Tooltip (HTML `title`-Attribut): zeigt Aktionsname + Datumsbereich

### Testdaten-Cleanup-Script ✅ (2026-06-19)
- `erp/database/truncate_testdaten.sql` — löscht alle Artikel/Kunden/Aktionsdaten
- Behält: kategorien, steuerklassen, artikel_typen, einheiten, lager, hersteller, merkmale, benutzer, rollen, system_einstellungen
- Technik: `DELETE FROM` statt `TRUNCATE` (InnoDB FK-Constraint); selbstreferentielle FK (vaterartikel_id) → erst Kinder, dann Väter löschen

### Qualitätslisten ✅ (2026-06-19)
- Filter in `artikel/liste.php`: Keine EAN / Doppelte EAN / Keine Bilder (via `<optgroup>` im Status-Dropdown)
- SQL-Subqueries in `ArtikelRepository::findAll()` + `countAll()` für alle drei Qualitätsprüfungen
- Qualitäts-Chips werden nur bei aktivem Filter angezeigt (nicht jede Zeile)
- Für Druck-Aufbereitung vorgemerkt: wenn Druck-Modul kommt, diese Listen als erstes

### Shell-Check ✅ (2026-06-19)
- Kategoriebaum rechts jetzt auf ALLEN Artikel-Shell-Seiten: `bearbeiten.php`, `achsen_zuweisen.php`, `achsen/liste.php` hatten `$kategorienBaum` gefehlt → nachgetragen
- Sidebar-Links bereinigt: tote `#`-Links `Bilder`, `SEO`, `Statistik` entfernt (kein Zielseite vorhanden)
- Sidebar Artikel: Liste / Neu erstellen / Kategorien / Merkmale / Preise & Aktionen

### Bilder-Modul ✅ (2026-06-19)
- Migration 045: `artikel_bilder` (id/artikel_id UNSIGNED, dateiname, alt_text, position) + `artikel_bilder_shops` (bild_id+shop_id → external_id, sync_status)
- `BilderRepository.php` — CRUD, setzeHauptbild (Position 0), verschiebePosition (schützt Position 0)
- `bild_upload.php` — PHP GD Resize max 1920px JPEG 85%, MIME-Check, Ordner auto-erstellt
- `bild_ajax.php` — Sammel-Handler aktion=hauptbild|position|alt_text
- `bild_loeschen.php` — unlink + DB
- `bilder.js` — Event Delegation auf #bild-grid, aktualisiereAlleKarten() nach jeder Aktion
- Drag & Drop Upload, ☆ Hauptbild-Swap, ↑↓ Reihenfolge, Alt-Text on-blur, Löschen mit Confirm
- PHP GD aktivieren in XAMPP: php.ini `extension=gd` auskommentieren
- Wasserzeichen: ERP speichert clean Original → Wasserzeichen beim Shop-Sync (GD on-the-fly), Admin-Einstellung pro Shop geplant
- WooCommerce-Sync noch offen (braucht echten WC-Server)

### Kunden-Modul ✅ VOLLSTÄNDIG (2026-06-19)
- Migrations 046 (zahlungsbedingungen), 047 (6 Kunden-Tabellen: kunden, kunden_adressen, kunden_ansprechpartner, kunden_dsgvo_consent, kunden_shops, kunden_merge_queue)
- Laufkunde: id=1, ist_laufkunde=1, fest in DB — Kasse-Standardkunde, kein Login
- **`src/core/Encryption.php`** — AES-256-GCM, per-Record IV, HMAC-SHA256 für E-Mail-Suche
  - Keys in `erp/config/encryption.php` (gitignored!) als 256-bit Hex
  - `encrypt(?string): ?string` / `decrypt(?string): ?string` / `hash(?string): ?string`
  - Crypto-Shredding für DSGVO Art. 17 Löschungen vorbereitet
- **`KundenRepository`**: transparente Ver-/Entschlüsselung — Views sehen nur Klartext
  - `verschluesseln()` / `entschluesseln()` als private Helfer
  - `nextKundennummer()`: KD-00001, KD-00002, …
  - Adress-CRUD mit Standard-Flag-Verwaltung
- **`KundenService`**: Validierung, E-Mail-Duplikat via Hash, Kundengruppen-Default (ist_standard=1)
- **`public/kunden/`**: liste, neu/speichern, detail (4 Tabs), bearbeiten/aktualisieren, status_setzen
  - detail.php Tabs: Stammdaten | Adressen | DSGVO/Consent | Bestellungen (Platzhalter)
  - Adressen: Neu-Modal + Edit-Modal (data-Attribute → JS pre-fill, kein AJAX nötig)
  - DSGVO: Consent-Log unveränderlich, Eintragen-Formular direkt im Tab
- shell_top.php: Kunden-Sidebar (Liste + Neuer Kunde) ergänzt

## Nächste Schritte (Priorität)

### Für die nächste Session vorgemerkt (Stand 2026-07-04, Session 24)
1. **Echter BFR-Hardware-Test** — Offline-Kasse ist jetzt funktional fertig (siehe Session 24 oben), nächster Schritt ist der reale Test mit Demo-Signaturkarte beim BFR-Hersteller.
2. **Lager-Verwaltungs-UI** — neue Lager anlegen/bearbeiten geht aktuell nur per SQL. Bewusst zurückgestellt bis die Offline-Kasse funktional brauchbar war (jetzt der Fall). Sollte ein Flag "für Offline-Kassen auswählbar" bekommen statt sich auf `lager.typ='messe'` zu verlassen.
3. **Nummernkreis-Verwaltung** — weder Kassenbon-Nummern (pro Kasse) noch Dokumenten-Nummern (`dokument_nummern`) sind irgendwo einsehbar/konfigurierbar. Ebenfalls bewusst zurückgestellt.
4. **Zentrale Chargen-Nachverfolgung** — artikelübergreifende Seite (Artikelsuche → Chargen-Dropdown → volle Bewegungshistorie), vermutlich bei `erp/public/lager/` neben dem bestehenden Chargen-Nachtrag. Siehe [[project_chargen_nachverfolgung]]. Die artikel-eigene Variante (Tab Lager in `artikel/detail.php`) ist bereits fertig (Session 24).
5. **Kassen-Identität (Online-Kasse)** — `bon.php`/`kassensturz.php` etc. haben `getKasse(1)` hart codiert, kein Mechanismus für "welche Kasse bin ich" bei einer zweiten Ladenkasse. Betrifft nicht die Offline-Kasse (deren Identität kommt über die Sync-URL). Passendes, bereits geplantes (aber ungebautes) Feature dafür existiert im Datenmodell: `arbeitsplaetze`-Tabelle mit Geräte-UUID-Token.

### Varianten-System UI ✅ komplett
1. ~~Achsen-Verwaltung~~ ✅
2. ~~Artikel: Achsen zuweisen~~ ✅
3. ~~VarKombi-Generator~~ ✅

### UI-Redesign: Shell + Components ✅ (2026-06-12/13)

**CSS-Dateien:**
- `public/css/variables.css` — CSS Custom Properties: Farben, Abstände, Layout-Maße
- `public/css/layout.css` — App-Shell CSS Grid + `.actionbar-sep`, `.actionbar-right`, `.sidebar-module-header`
- `public/css/components.css` — `.card`, `.btn`/`.btn-primary`/`.btn-secondary`/`.btn-danger`/`.btn-sm`, `.chip`/`.chip-aktiv`/`.chip-inaktiv`/`.chip-auslauf`, `.erp-table`, `.filter-bar`, `.erp-input`, `.erp-select`

**PHP Includes:**
- `public/includes/shell_top.php` — dynamisch: `$pageTitle`, `$activeModule`, `$actionBarContent`; Sidebar auto-generiert per `match($activeModule)`
- `public/includes/shell_bottom.php` — schließt Shell
- `public/img/logo.png` — Logo (aus D:\ERP\LOGO.png kopiert)

**Migriert:** `artikel/liste.php` ✅ — Shell + alle Component-Klassen, Action Bar, Chips

**Verwendung auf jeder Seite:**
```php
$pageTitle        = "Seitenname";
$activeModule     = "modulname";   // dashboard|artikel|lager|kunden|verkauf|versand|retouren|einkauf|buchhaltung|lieferanten
$actionBarContent = <<<HTML
<a href="..." class="btn btn-primary btn-sm">+ Neu</a>
<button class="btn btn-secondary btn-sm">Kopieren</button>
<div class="actionbar-sep"></div>
<div class="actionbar-right">
    <button class="btn btn-secondary btn-sm">Aktion ▼</button>
</div>
HTML;
require_once __DIR__ . '/../includes/shell_top.php';
// → Seiteninhalt (Cards, Tabellen etc.)
require_once __DIR__ . '/../includes/shell_bottom.php';
```

**Finetuning (später):**
- URL-Rewriting via `.htaccess` (mod_rewrite) — hübsche URLs statt vollständiger `.php`-Pfade
- Größen-Feinabstimmung Nav/Sidebar exakt auf Mockup-Maße

~~**Nächste Schritte UI:** Restliche Seiten auf Shell migrieren (detail.php, neu.php, bearbeiten.php, lager/, lieferanten/)~~ ✅ FERTIG (2026-06-19)

### Artikel-Modul: Noch offen
- **Merkmale-UI** — Formular zum Befüllen (Nadelstärke, Garngruppe, Maschenprobe) — spätestens mit Shop
- **Preistabellen-UI** — alle Kundengruppen + Staffelpreise (derzeit UI nur für Endkunde)
- **Bestellvorschläge** — beim Einkaufsmodul vollenden
- Seriennummern — geplant
- ~~Bilder-Upload~~ ✅ fertig
- ~~Qualitätslisten~~ ✅ fertig

### Neue Module (Reihenfolge)
4. ~~**Kundendatenbank**~~ ✅ FERTIG (2026-06-19)
5. ~~**Bestellwesen**~~ ✅ FERTIG (2026-06-23):
   - Migrations 055–059; 059: lieferzeit_text auf bestellung_positionen
   - public/bestellungen/: liste, neu, detail, bearbeiten (Header+Positionen+neu hinzufügen), aktualisieren, speichern, stornieren, rechnung_speichern
   - public/wareneingang/: index (EAN-Scan+Kacheln+Sammelliste), detail (Scan+✏Artikel-bearbeiten), speichern, abschliessen
   - Typeahead-Suche: ?lieferant_id=X&q= (neu.php) / ?alle=1&q= (bearbeiten.php neue Positionen)
   - **Session-Breadcrumb Pattern** (WE → Artikel → zurück):
     - Punkt 2: EAN nicht gefunden → artikel_vorbereiten.php → artikel/neu.php (EAN vorbelegt) → zurück
     - Szenario B: ✏ in WE-Detail → artikel_bearbeiten_vorbereiten.php → artikel/bearbeiten.php → zurück
   - **Retroaktive Bestellung** (Sammelliste): Artikel ohne offene Bestellung → Sammelliste → bestellung_aus_durchlauf.php (anlegen+sofort buchen)
   - **ArtikelRepository Bugfix**: Qualitätslisten `typ='ean'` → `typ='GTIN13'`
### Modulpflege ✅ FERTIG (2026-06-23)
- **JS auslagern**: 21 `.js`-Dateien aus 21 PHP-Seiten extrahiert — alle inline `<script>`-Blöcke raus
  - Muster: `<script>window.VAR = <?= $phpVar ?>;</script>` + `<script src="/mealana/js/xxx.js"></script>`
  - Alle JS-Dateien unter `erp/public/js/` — cachebar, übersichtlich
- **Bedienungsanleitung**: `public/bedienungsanleitung.php` mit TOC + Kapitel-Platzhaltern
  - Erreichbar via 📖 in der Top-Navigation (immer sichtbar)
  - Kapitel für alle Module + Fertig/Geplant-Badges — wird pro Modul weiter gefüllt

6. **Auftragsmodul/Verkauf** ✅ WEITGEHEND FERTIG (aktualisiert 2026-06-26):
   - Migrations 060–068, 076; AuftragRepository + AuftragService vollständig
   - public/auftraege/: liste, neu, detail, bearbeiten, speichern, aktualisieren, stornieren, status_ajax, artikel_ajax, kunden_ajax
   - Dokumente: Rechnung (PDF), Auftragsbestätigung, Lieferschein, Abholzettel, Gutschrift (Vollstorno + Teilgutschrift)
   - **Zahlung buchen** (Migration 076 — auftrag_zahlungen):
     - detail.php: Buchungsformular (Betrag vorausgefüllt, Datepicker, Notiz), Zahlungsverlauf-Box
     - Teilzahlung → Status 'teilbezahlt'; Vollzahlung → 'bezahlt'; Summe > Gesamt → Überbezahlt
     - liste.php: Chips Teilbezahlt/Überbezahlt + Filter für alle Zahlungsstatus inkl. Überbezahlt
   - **Mahnwesen-Cronjob** (erp/cron/mahnwesen.php): 14+Tage Erinnerungsmail, 30+Tage Storno+Mail
   - **Mail-System** ✅ VOLLSTÄNDIG (2026-06-28): basis_layout mit Logo+Social-Footer, persönliche Anrede in allen Templates, auftragsbestaetigung (ÜV-Warnung, Status-Nachricht, Bankverbindung), versandbestaetigung (Positionen, Tracking), zahlungseingang (NEU), Auto-Rechnung+Mail am Packplatz, Zahlungsmail nach Buchen
   - Migration 090: social_instagram/facebook/tiktok/youtube/pinterest/firma_web in system_einstellungen
   - Einstellungen/Firma: Karte "Online-Präsenz & Social Media"
   - DokumentService: holeOderErstelleRechnung() mit neu_erstellt-Flag
   - shell_bottom.php: Page-Loader Overlay global (zeigt bei Link/Form, Ausnahmen: _blank/Anker/data-no-loader/AJAX)
7. **Buchhaltung / Artikelgruppen** ✅ FERTIG (2026-07-01):
   - Migration 096: `artikel_gruppen` (11 Startwerte 4000–4900) + FK `artikel_gruppe_id` an `artikel` + `versandklassen`
   - `public/buchhaltung/artikel_gruppen.php` — CRUD mit Modal, Warnung getrennt Väter vs. Kinder
   - Versandklassen-CRUD in `versand/index.php` mit Artikelgruppen-Dropdown (unter PLC-Einstellungen)
   - `ArtikelRepository`: `artikel_gruppe_id` in insert/update/propagiereZuKindern/findById + Qualitätsfilter `keine_gruppe`
   - `ArtikelService::saveKind()` + `validiere()`: Pflichtfeld, VATER→KIND-Vererbung
   - Artikel-Formular (neu/bearbeiten): Dropdown; detail.php: 3er-Grid (Hersteller|Steuerklasse|Artikelgruppe) + Warnung bei leer
   - `KassenService`: Artikelgruppen-Umsatz in `sammleAbschlussDaten()` + `getPeriodeKennzahlen()`
   - Abschluss-Seiten (X/Z-Bon + Periodenabschluss): Tabelle "Umsatz nach Artikelgruppe" mit USt-Aufschlüsselung
   - Buchhaltung-Topnav-Link aktiviert (war zuvor `erp-nav-link-disabled`)
8. **Kasse** ✅ Phase 1+2 FERTIG (zuletzt 2026-06-29):
   - Migration 077: kassen, kassen_bons, kassen_bon_positionen, kassenbuch, offene_auswahl
   - public/kasse/: 16 Dateien — shell, index, bon, ajax_artikel, bon_speichern, bon_druck, kassenbuch, kassensturz, offene_auswahl, bon_journal, bon_stornieren
   - KassenService: erstelleBon, storniereBon, findArtikelByCode (FIFO-Charge), X-Bon/Z-Bon, Kassenbuch, Offene Auswahl
   - Features: EAN-Scan, Vater→Variante-Auswahl, Divers-Artikel (freier Preis), Rabatt, Bar+Rückgeld, Karte extern (SumUp/Bankomat), Gutschein, Kombi, 80mm Browser-Druck, Zählhilfe
   - **Abholbereit+bezahlt Flow ✅ (2026-06-29)**: exakt/retour/extra/mix; kein Bon wenn exakt, Retour-Bon mit Barauszahlung, Extra-Bon nur für Extras; Gutschein-Hook vorbereitet
   - **K1-Bon Laufkunde Bug ✅ (2026-06-29)**: kunden_snapshot immer vom Original-Auftrag kopieren
   - **Chargen-Dialog ✅ (2026-06-29)**: Overlay ov-charge — Charge wählen/nachzutragen/ohne; bon_speichern.php Rückbuchung liest Charge aus auftrag_positionen
   - **Namenssuche ✅ (2026-06-29)**: Artikel-Suche Modal, sucheArtikel() LIMIT PDO::PARAM_INT Fix
   - RKSV/BFR-BONit ✅ FERTIG (2026-07-02, siehe oben) — Phase 2 noch offen: Bon-Park, A4-Bon als Rechnung
   - Druckkonfiguration: 80mm Thermodrucker als Windows-Standarddrucker setzen; @page { size: 80mm auto }
8. **Packplatz/Picklisten** — Kommissionierung, Packliste
9. **Versandmodul** — Österr. Post/PLC fix eingebaut, erweiterbar: DHL/DPD/GLS/UPS. Paketschein, Tracking, Versandkosten. Verbunden mit Packplatz.
10. **Inventur/Umbuchung (MOBILE-FIRST)** — PWA, EAN-Scan via Kamera, Bestand + Reservierung prüfen, Zählliste, Abschluss mit LOG
11. **Shop-Anbindung** — REST API, Multi-Shop Hub-and-Spoke

### UI-Entscheidungen (festgelegt)
- **Kategorie-Auswahl im Artikel-Formular:** Modal (JS-Overlay), kein Tab/Redirect. Kategoriebaum + "Neue anlegen" + "Übernehmen". Kein Datenverlust.
- **Artikel-Detail:** Tab-Navigation (Stammdaten / Varianten+Kinder / Lager / Lieferanten / Bestellhistorie / Verkaufshistorie / Statistik / Dateien)
- **Statistik-Tab:** Topseller-Ranking aus Verkaufsanzahl + Umsatz — auch für Shop-Integration verwendbar
- **Barbara (Jackys Frau)** schaut bei UI-Entscheidungen mit — SVG-Mockup-Stufe nicht überspringen, bevor HTML gebaut wird

### Workflow
- Jedes neue Modul startet mit Referenz-Check: was machen große WAWIs, was brauchen wir extra

### Planned Modules (Future)
- Gutscheinmodul
- Import-Modul (JTL-WAWI CSV)
- Aktions-/Sonderpreismodul
- Bestellwesen (Lieferantenbestellungen)
- Inventur-Workflow
- Retouren
- Online shop integration via REST API
- Import module (JTL-WAWI, CSV)
- Promo/discount engine

## Update 2026-08-11: JTL-Archiv-Import (Kunden+Aufträge) + Lieferanten-EK/Lagerbestand-Import + Auftragsliste-Zeitraum-Filter

Details siehe `.claude/memory/project_jtl_kunden_auftraege_import.md`, `.claude/memory/project_auftragsmodul.md`.

- **JTL-Kunden+Aufträge-Archiv-Import** ✅ FERTIG: neuer Kanal `jtl_archiv` (Migration 164), Kunden-Dedup über eigene n:1-Zuordnungstabelle `kunden_jtl_referenzen` (Migration 165 — löst ab, was Migration 164 als 1:1-Spalte versucht hatte). Neuer Service `JtlArchivImportService` + zwei CLI-Skripte (`scripts/jtl_archiv_import_kunden.php`, `jtl_archiv_import_auftraege.php`, `--dry-run`-fähig, idempotent). Fehlende Artikelnummern in Bestellpositionen bekommen einen eigenen Platzhalter-Artikel (`artikelnummer = 'JTL-<Original>'`, inaktiv) statt des Kassen-99er-Musters. Auf Dev importiert: 6.775 Kunden, 39.191 Archiv-Aufträge (01.09.2013–11.08.2026).
- **`AuftragRepository::insertArchiv()`** neu — anders als `insert()` übernimmt sie `auftrag_nr`/`erstellt_am`/`zahlungsstatus`/`lieferstatus` direkt aus historischen Daten statt sie über `dokument_nummern` zu generieren bzw. hart auf 'neu'/'ausstehend' zu setzen.
- **JTL "Eigener Export"** (Lieferanten-EK-Preise + Lagerbestand/Charge) ✅ FERTIG: neues Skript `scripts/jtl_eigener_export_import.php`, füllt `artikel_lieferanten` und `lagerbestand` (immer `lager_id=1` Ladengeschäft). Wird vor Go-Live nochmal als Basis für die Startinventur gezogen.
- **Auftragsliste-Zeitraum-Filter** ✅ FERTIG (`public/auftraege/liste.php`): Presets Dieser Monat/Dieses Quartal/Letzte 6 Monate/Dieses Jahr/Jahr-Monat-Auswahl/Freier Zeitraum, wiederverwendet das Zeitraum-Filter-Muster aus `statistik.php`. `AuftragRepository::findAll()`/`AuftragService::getAll()` um optionale `$von`/`$bis` erweitert.
- Vierter Kanal-Fall `jtl_archiv` ("Archiv") überall ergänzt wo `kanal` behandelt wird: `auftraege/liste.php`, `detail.php`, `statistik.php`, `StatistikRepository` (inkl. neuer `umsatz_archiv`-Bucket), `kasse/ajax_auftrag_laden.php` (Archiv von Kassen-Retouren ausgeschlossen).

## Update 2026-08-11 (Abend, Nachfund): Vater→Kind-Vererbung lief bei 841 Vätern noch nie + Spalten-Picker-Bug

Details siehe `.claude/memory/project_datenqualitaet_20260811.md`.

- **Root Cause:** `ArtikelRepository::propagiereZuKindern()` läuft nur bei einem UI-Vater-Speichern. 841 JTL-importierte Väter wurden seit Anlage nie einzeln gespeichert → Vererbung lief für 15.135 Kind-Artikel nie, über alle 24 vererbten Felder hinweg. Kein Import-Bug (verifiziert: weder JTL-Archiv- noch Eigener-Export-Import schreiben diese Felder) — vorbestehende Lücke, durch den neuen Lagerbestand erstmals sichtbar geworden.
- **Business-relevant:** `charge_pflicht` bei 1.177 Kindern fehlte trotz Vater-Pflicht (Farbkonsistenz-Risiko), `grundpreis_anzeigen` bei 1.565 Kindern fehlte (gesetzlich vorgeschrieben).
- **Fix:** `erp/scripts/backfill_vater_kind_sync.php` (`--dry-run`-fähig) ruft die bestehende `propagiereZuKindern()` für alle betroffenen Väter auf — kein eigener Feldabgleich, garantiert identisches Ergebnis zum normalen UI-Speichern. Live gelaufen, 0 Abweichungen danach verifiziert.
- **Separat gefixt:** `artikel/spalten_einstellung_speichern.php` hatte eine eigene, veraltete Spalten-Whitelist ohne `artikelgruppe` — Checkbox ließ sich anhaken, wurde aber nie gespeichert.

## Update 2026-10-10: Papier-Messe Klicktest + Kassen-Tageslosung

- Papier-Messe klickgetestet ✅; Fixes: Nacherfassung "Netzwerkfehler" (PHP-Warning im JSON), Bon-Vermerk "Nacherfassung Messe-Beleg Nr. X", optionale "Begründung Differenz" im Messe-Abschluss (Migration 203)
- Lagerbewegungen: Umlagerungs-Paare als eine Zeile "A → B", Messe-Referenzen lesbar, Vorher/Nachher chargengenau (LagerService)
- Buchhaltungs-Export: Kassen-Tageslosung je Tag × Kasse × Messe, Belegnr = Bon-Spanne; Z-Bon mit Abschnitt "Davon Nacherfassungen"; Kassen-Retoure "Erstattung als Gutschein" gegen 3230
- Auftrag-Zahlart 'karte' (Migration 204) — Bankomat-Bons waren im Spiegel-Auftrag "gemischt"
- Live-Deploy offen: Migrationen 201–204
- Reihenfolge bis 1.0: Kassenblock-Rest (Offline-Divers) → Offline-Kasse light (Sunmi/pluson) → Partner-Abrechnung → Lizenzserver → 1.0

## Update 2026-10-26: Offline-Divers + Partner-Abrechnung Schritte 1–4

- Offline-Messekasse: Freier Artikel mit Artikelgruppe (Kacheln/Steuer-Tasten/Numpad), Gruppe kommt beim Resync mit
- Offline-Kasse light verschoben bis das Sunmi zu Hause ist (2 Oberflächen: Tablet quer + Sunmi hoch)
- Partner-Abrechnung nach Antworten der Steuerberatung (nie gegenverrechnen; Fremdrechnung = nie unser Umsatz, keine RKSV):
  - Schritt 1 Stammdaten (Migr. 205): Verkaufsart fremdrechnung/kommission/spende, Adresse, KU-Text, Kunde/Lieferant
  - Schritt 2 Kasse/Bon (Migr. 206, `PartnerBon`): ein Bon, Partner-Abschnitte, Signatur/Steuer/Spiegel-Auftrag nur eigen, Spende-Bargeld nicht im Kassenstand, Z-Bon Partnerumsätze
  - Schritt 3 Partner-Konto (Migr. 207): Saldo, Auszahlung + Zahlungsaviso ZA-…, Spendenliste, Kontrollliste Kommission (EK beim Lieferanten)
  - Schritt 4 Fachmiete (Migr. 208): monatlich im Voraus, 2 Tage vor Monatsende, Beginn Monatserster/Ende Monatsletzter, je Partner+Monat eine Rechnung, `cron/fachmiete.php`
  - Partner-Artikel: Suche beim Übernehmen, Nummer auto XPnn-0001, "+ Neuer Artikel" direkt beim Übernehmen, normale Anlage sperrt Gruppe Partnerware
- Offen: Schritt 5 Buchhaltungs-Export (Fremd/Spende noch als Erlös!), Konto 4800 + Partner-Konten mit Babsi, Cron eintragen, Klicktests, Live-Deploy Migr. 201–208

## Update 2026-10-28: Partner-Export, Abholorte, Artikelbilder auf Belegen

- Partner Schritt 5 Buchhaltungs-Export (Migr. 209): Kommission → 4080 Erlös; Fremdrechnung → 3710 und Spende → 3720 als Verbindlichkeit/Durchlauf (satz 0), Spende-Bargeld in der Spendenlade nie gebucht; Partner-Auszahlungen 3710/3720 S gegen Kassa/Bank. Konten in Export → "Partner-Konten" wählbar (Babsi ändert bei Bedarf selbst)
- Fachmiete-Rechnung ohne Versandart/Abholhinweis, eigener Dankessatz; Cron `cron/fachmiete.php` als Windows-Aufgabe "MeaLana Fachmiete" täglich 06:00
- Abholorte (Migr. 210, `AbholortService`): Tabelle `abholorte` + `lager.abholort_id` + `auftraege.abholort_id`; Wollboutique Bahngasse 13 = Standard. Abholort kommt beim Packen aus dem Lager (meiste Artikel), Handwahl im Auftrag nur bei Selbstabholung; erscheint auf Abholzettel, Abhol-Mail, AB, Rechnung. Einstellungen → Tab Abholorte
- Fix Auftragsansicht: Artikelbild mit vollem Pfad, Vaterbild als Fallback
- Artikelbilder auf Belegen (Migr. 211, `BelegBilder`): je Beleg/Mail einschaltbar (Einstellungen → System), feste Größe, 80-mm-Bons nie; `Mailer::bilderEinbetten()` bettet alle data:-Bilder (auch Logo) als CID ein — Gmail-Test ok
- Test-Partner "TEST_Partner_Fix_Check" bleibt bewusst in der Dev-DB
- Offen: Klicktests Abholorte/Partner/Fachmiete/Offline-Divers, Live-Deploy Migr. 201–211; nächster Roadmap-Schritt Offline-Kasse light (wenn Sunmi da) → Lizenzserver → 1.0

## Update 2026-10-29: Klicktest-Runde Mietfach / Z-Bon / Nummernkreise

Details siehe `.claude/memory/project_klicktest_fixes_20261029.md`. Migrationen 212–213.
- Mietfach-Modal: Standard-Mietpreis "netto", Hinweis bei belegtem Fach (inaktiv sperrt nur neue Vermietungen, Vertrag läuft weiter). Mietrechnung nutzt jetzt den eigenen Nummernkreis MR (`erstelleRechnung(..., $nummernkreis)`); Händler HL/HR/HS waren schon richtig
- Z-Bon: eigener Nummernkreis je Kasse `K1-Z-00001` (ohne Jahr), X-Bon ohne Nummer (`K1-X-JJJJMMTT-HHMMSS`), Verkaufszähler zählt nur noch Verkauf/Storno (MAX statt COUNT) → keine Lücken mehr. Migration 212 hat bestehende Z/X umbenannt
- Z-Bon deckt einen **Zeitraum** ab (seit dem vorigen Z-Bon, `kassen_abschluesse.bis_zeitpunkt`, Migration 213, `KassenService::zBereich()`): strikt in Tagesreihenfolge, zweiter Z-Bon am selben Tag bei Buchungen nach dem ersten, nachträglicher Z-Bon mit Kassenstand am Ende des Zeitraums
- `cron/z_bon_auto.php`: Jarvis holt fehlende Z-Bons aller Kassen um 00:05 nach (Windows-Aufgabe "MeaLana Z-Bon automatisch", einmal pro Server)
- Bon-Storno nur am selben Tag und solange der Bon auf keinem Z-Bon steht (`stornoSperrgrund`), sonst Retoure — RKSV
- **Bugfix:** Tages-/Periodenkennzahlen zählten stornierte Bons in Umsatz + Zahlungsarten mit (Kassenstand/Steuer/Export nicht). Kassensturz zeigt jetzt Kassiert gesamt → Partner (Fremdrechnung/Spende) → Eigener Umsatz + stornierte Bons
- A4-Druck X/Z-Bon: Ränder unabhängig vom Druckdialog ("Ränder: Keine" vom 80-mm-Bon) per Druckrahmen-Tabelle, keine Überschrift allein am Seitenende
- Offen: restliche Klicktests, Live-Deploy Migr. 201–213 + Windows-Aufgaben am Server

## Update 2026-10-31: Modulgespräch, Soft-Go-Live-Plan, Nummernkreis-Kürzel je Shop

Details siehe `.claude/memory/project_soft_golive_sockenwolle.md`, `project_lizenzierung_preise.md`, `project_dropshipping.md`.
- Entscheidungen 30.10.: Grundmodul inkl. Verkauf 790 €, Gutscheine + Dropshipping je eigenes Modul 190 €. Soft-Go-Live: 1.0 live nur mit Sockenwolle-online (Shop JTL→Woo), Rest bleibt vorerst auf JTL, MeaLana zuletzt
- Reihenfolge: Kürzel ✅ → Dropshipping → Lizenzserver → 1.0-Check → Woo-Shop Sockenwolle + Soft-Go-Live
- **Nummernkreis-Kürzel (Migr. 214):** `shops.nr_kuerzel` (BIO/SOW, '' = Hauptshop MeaLana) + `dokument_nummern.kuerzel` NOT NULL DEFAULT '' (bewusst nicht NULL, sonst greift der UNIQUE `typ,kuerzel,jahr` nicht). Eigener Zähler je Shop: `A-SOW-2026-00001`, `R-SOW-…`, `GS-SOW-…`
- `DokumentRepository::naechsteNummer($typ, $jahr, $kuerzel = '')` (Präfix aus eigener Kürzel-Zeile, sonst Hauptshop-Zeile) + `kuerzelFuerShop(?int)`. `AuftragRepository::insert()` hat kein hartes 'A-' mehr. Rechnung nur bei `$nummernkreis === 'rechnung'` mit Kürzel (MR bleibt ohne), GS mit Kürzel. Laden-Belege (Bon, Z-Bon, MR, Partner, Händler) nie
- Einstellungen → Kanäle: Feld „Nummernkreis-Kürzel“ (A-Z/0-9, max. 5, eindeutig), gesperrt ab dem ersten Auftrag des Shops (auch serverseitig geprüft)
- JTL-Formate kollidieren nicht (MeaLana `R-40550102026`, Bio `R-BIO-xxMMJJ`, Sockenwolle `R-SW-xxMMJJ`)
- Offen: Live-Deploy Migr. 201–214

## Update 2026-11-01: Dropshipping, Lizenzserver, Paperless, 1.0-Check (Onboarding, Update-Weg)

Details in `.claude/memory/` (project_dropshipping, project_lizenzierung_preise, project_paperless_rechnung_modul, project_1_0_check, project_update_mechanismus). Migrationen 215–222.
- **Dropshipping** (215): Strecke über Lieferanten (Lang Yarns), Karte im Auftrag, „Strecke möglich“ in der Pickliste. Klicktest „Versendet + Tracking“ offen.
- **Lizenzserver** (216–219): `src/core/Lizenz.php` (ECDSA-signierte .lic, Module/Mengen/Wartung, Schloss im Menü), Superadmin-Übergabe, Generator nur mit Schlüsseldatei (`src/modules/lizenzgenerator/`, `tools/lizenz/`). Hauslizenz L-100001-19.
- **Paperless** (220): Belegseite `beleg-portal/` läuft auf beleg.mealana.at (SQLite/MySQL, API-Schlüssel), Kasse „📱 Beleg per QR“, „Ohne Druck“ entfernt, nicht gescannte Belege nach 60 s gelöscht. Klicktest ✅.
- **Hauptlogo** aus den Firmendaten: `src/core/Firmenlogo.php` (vorher immer `shops.id=1`).
- **Einrichtungs-Assistent** (221): `src/modules/einrichtung/OnboardingService.php`, `public/einrichtung/` — Pflicht Firma/Superadmin/Lizenz/Steuer/Lager sperrt das ERP, empfohlen je Lizenz; Login-Weiterleitung, Banner, ··· → Einrichtung.
- **Update-Weg** (222): `tools/paket/bauen.php <version>` (signiertes ZIP über PharData, „Was ist neu“ aus `docs/versionen/<v>.md`), `src/core/Migrator.php`, `src/modules/update/UpdateService.php`, ··· → 🔄 Updates (DB-Sicherung Pflicht, Wartungsmodus, Zurückspielen). Ab 1.0 kein `git pull` mehr auf Live.
- **Funde aus der frischen Testinstallation** (Baseline 123 + Migrationen): 208/219 Einheit „Stk“, Baseline ohne Kundengruppen, MeaLana-Abholort + Lizenzartikel in jeder Installation (jetzt nur bei MEALANA), Fußleiste mit festen Platzhaltern, „MEALANA KG“ als Formular-Vorgabe — alles behoben bzw. für die Baseline 1.0 notiert.
- **Entscheidungen:** Steuerprofil (KU/EA/Ist) → 1.1 vor dem ersten Fremdkunden; Live wird komplett neu aufgesetzt (Shops: indra-design → sockenwolle-online → bio-wolle → MeaLana zuletzt); Offline-Kasse light nach 1.0.
- **Nächste Session:** Live-Server + indra-design-Shop zurücksetzen, frisch installieren, Onboarding mit Babsi, Backup-Strategie direkt am Live-Server.

## Update 2026-11-13: Konfigurator-Plattenmaß (Migr. 239), Testplan Bio + Indra

Details in `.claude/memory/` (project_konfigurator_modul, project_shop_tests_ueber_dev, project_indra_design_eu).
- **Plattenmaß-Prüfung** (239): `konfig_bausteine.schild_breite_mm/schild_hoehe_mm` (Größe als Rechteck inkl. Aufhängung, immer +9 mm: 150x159 … 300x309, 380x389), `artikel.platte_breite_mm/platte_hoehe_mm` (sicheres Maß, z.B. 395x395). `KonfigBausteineService::passtAufPlatte()` (Jacky), `leseMass()`, Spalten auf Artikel → Schild-Bausteine. Shop-Snippet 34170 sperrt zu kleine Platten + prüft serverseitig; Kasse nur Hinweis „Platte zu klein“. `berechnePreis()` bewusst nicht blockiert (Shop-Import nutzt es). Keine Ausbeute-Rechnung (Jacky verschachtelt von Hand).
- **Bio:** keine volle Testrunde, nur Kurztest (1 Bestellung bis completed + Widerrufsformular).
- **Nächste Session (14.11.):** Indra-Umschaltung mit Test über Dev (Dev vorher wie Live einstellen: Babsi online + Kürzel INDRA, Artikel übergeben), dann Live-Update inkl. 239 + Snippet 34170, danach alle 3 Shops online.

## Update 2026-11-14: Alle 3 Shops online (indra als EU, SOW, Bio), Pakete 1.0.12 + 1.0.13

Details in `.claude/memory/` (project_indra_design_eu, project_bio_wolle_aufbau, project_sow_umstellung, project_woo_shop_checkliste).
- **indra-design = Einzelunternehmen Barbara Indra (KU)**: Rechtstexte EU (alter Stand `shop/rechtstexte/indra/live_vor_umstellung_20261114/`), Germanized Kleinunternehmer (§ 6 Abs. 1 Z 27 UStG), Woo-Steuer aus, Fuß/Copyright ohne KG, Artikeltexte ohne „Label der MEALANA KG“ (`live_artikeltexte_ohne_kg.sql`, auch `&ndash;`-Variante). Dev-Test: R-INDRA-2026-00001 ok.
- **Fixes 1.0.12**: Mail bei Partner-Auftrag → Absender/Gruß = Partner (75c7076); Mails ohne MwSt. bei Kleinunternehmer, Zahlungsmail mit Versandzeile + echter MwSt. aus `auftraege.steuerbetrag` (betraf auch KG), Belegfuß 15 mm statt 0 (9a5814c). Dazu Plattenmaß (239), Kuvert, Artikelliste.
- **Fix 1.0.13**: Shop-Sync überträgt `tax_class` (vorher alles 20 %, Bücher falsch) – Zuordnung über AT-Satz der Woo-Klassen (`ShopSyncService::steuerFelder()`, Client `listeSteuerklassen/listeSteuersaetze` mit Blättern); Migr. **240** markiert Artikel ≠ 20 % zum Neu-Senden (a28cadd).
- **Shops**: Mail-Snippet indra #34191 auf aktuelle Fassung (keine „Hinweis“-Mails), Datumsformat indra `j. F Y`/`H:i`. Bio-Kurztest über Dev ✅ (Widerruf-Bestätigen braucht WP-Anmeldung im Kanal). Wartung aus: indra 35329, Bio 1109, SOW 25 (`.claude-browser-tools/wartung_schalten.js`).
- **Offen**: erste echte Bestellung je Shop genau prüfen; Steuerberatung (Bestandsübergang EU, Gutschein-Auszahlung).

## Update 2026-11-14 (Nachmittag/Abend): Preis-Massenaktion, Mengen-Aktionen, Kasse-Sale, Shop-Preis-Fix, Bestandskorrektur – 1.0.14 bis 1.0.16 LIVE

Details in `.claude/memory/` (project_idee_massenaktion_preis, project_mengen_aktionen, project_1_0_check, project_rksv_exporte_fremdumsatz, project_roadmap_reihenfolge).
- **Preise ändern (Massenaktion)**: Artikelliste → „💶 Preise ändern“ (`artikel/preise_massen.php`, `PreisMassenService`). Ziel/Basis (Standard, Kundengruppen, UVP), ±%/±€/fest, Rundung aufwärts (`rundePreis()` von Jacky), Vorschau mit Überschreiben, Protokoll `preis.massen` mit Artikelnummer/Name. Fund: Kinder haben eigene Preiszeilen, kein echtes Vererben.
- **Mengen-Aktionen** (Migr. 241–244): „4 für 12 €“, „3 für 2“, Paketpreise (Raunzmarker). Rechenkern PHP + JS gleich (`MengenAktionRechner`, `js/mengen_aktion_rechner.js`, 17 Prüffälle `erp/tests/mengen_aktion_*`, Test prüft Plugin-Kopie). Rabatt gleichmäßig verteilt, kein doppelter Rabatt. Kasse live + Server rechnet nach (Bon-Zeile `preis_vorher_brutto`/`aktion_hinweis`). Shop: **NAHTLOS Connector 1.7.1** auf allen 3 Shops (Block-Warenkorb, Badge neben Preis, Hinweis „noch x Stück“, Badge nur wenn es spart). Live: „Weihnachtsanhänger 3 für 12 €“ aktiv, **Snippet 34685 aus**.
- **Kasse**: Sale-/Aktionspreise kommen jetzt an (`KassenService::mitEffektivPreis`), vorher immer Standardpreis.
- **Fix Shop-Preis 1.0.15** (Migr. 245): regular_price war die **UVP** statt des VK (Anhänger 3,50 statt 4,50; ~1.500 Artikel abweichend). Jetzt Normalpreis; Preis-/Sale-/Aktionsänderungen markieren den Artikel (`PreisService::fuerShopMarkieren`, Cron `preiswechselMarkieren` für Beginn/Ende).
- **1.0.16** (Migr. 246): „± Bestand korrigieren“ im Artikel → Lager (Bewegung „Korrektur“ mit Grund, Recht inventur.anlegen); Einzelartikel-Inventur mit Lagerwahl, Bug „Bitte ein Ziel für den Scope wählen“ (Browser-Autovervollständigung) behoben.
- **Artikelliste**: Kategorie „Fertige Schilder“ zeigt ihre Schilder wieder (12d8371).
- **Neue Reihenfolge** (Jacky): ~~Massenaktion~~ ✅ → ~~X-für-Y~~ ✅ → Offline-Kasse light → Update-Weg → Google Shopping/Search Console → Newsletter → Steuerprofil → Lang-CSV-Import, dann neu reihen. Auf der Liste: RKSV §7 (DEP über BFR `/control/export`) + §131-Export, Badge „Fremd“ in Auftragsliste, UVP-Anzeige im Shop, Staffelpreise wirkungslos, Mengen-Aktionen an Messe-Kasse, SPF/DKIM nach Server-Umzug.
- Plugin-ZIP mit Python (Pfade mit „/“) bauen, nicht PowerShell Compress-Archive. Nächste Migration **247**.

## Update 2026-11-15: RKSV-Exporte, Mobil-Messe, Google-Felder, Newsletter komplett – 1.0.17 bis 1.0.20 LIVE

Details in `.claude/memory/` (project_rksv_exporte_fremdumsatz, project_kasse_naechste_punkte, project_google_shopping_search_console, project_newsletter_slider_ideen, project_1_0_check).
- **1.0.17** (Migr. 247): Badge „Fremd“ + Fremdumsatz aus Dashboard/Statistik, DEP-Export (§7, über BFR `/control/export`), §131-ZIP, Update-Weg entfernt veraltete Dateien + „Was ist neu“ über Zwischenversionen, Mengen-Aktionen an Messe-Kasse, UVP nur noch echter UVP.
- **1.0.18** (Migr. 248): Mobil-Messe am Sunmi = Offline-Kasse light ohne Signatur (Belegerteilungspflicht), Nacherfassung, Rückkehr bucht Lager, Nummern je Messe.
- **1.0.19**: GTIN/Yoast-Meta/Alt-Texte ans Woo, Komplettabgleich abbrechen, Gutschein-Betreff je Shop, Assistent. Nach Live offen: Komplettabgleich je Shop + `scripts/alt_texte_nachziehen.php`.
- **1.0.20 Newsletter** (Migr. 249–253), Modul `src/modules/newsletter/`, Seiten `public/newsletter/`:
  - Empfänger je Shop (verschlüsselt, Nachweis), JTL-Import (CSV/SQL), Recht `newsletter.verwalten`.
  - An-/Abmeldung + Double-Opt-in über die Belegseite (`beleg-portal/newsletter.php`, `api.php` nl_*); Abgleich im Cron `shop_sync` (`NewsletterPortalService`).
  - Editor mit Bausteinen im Shop-Design (`NewsletterService`, `NewsletterRenderer`, `js/newsletter_editor.js`), Testmail.
  - Versand (`NewsletterVersandService`, **neuer Cron `cron/newsletter_versand.php` alle 5 Min**): max. 100/h je Postfach, Bilder + anonyme Zähl-Links über die Belegseite, List-Unsubscribe; `Mailer::sende()` hat 7. Parameter `$kopfzeilen`.
  - Segmente (`NewsletterSegmentService`) gebaut, Schalter `newsletter_segmente_aktiv` = aus.
  - Shops: Connector **1.8.0** auf indra/SOW/bio, Seite `/newsletter/` + Fußzeilen-Link (`.claude-browser-tools/nl_formular_einbauen.js`). Offen: echte Test-Anmeldung, JTL-Formular MeaLana, erster Newsletter.
- **Achtung Dev**: `paperless_url` zeigt auf die ECHTE beleg.mealana.at, globales SMTP ist echt → Mailtests nur über `smtp_sink.php` (Scratchpad) und lokale Portal-Kopie; Tests stellen Einstellungen auch bei Absturz zurück.
- Nächste Migration **254**. Nächste Session: Fehler beim Artikel anlegen/kopieren (Jacky).

## Update 2026-11-16: Varianten-Muster, Vater-Bestand, Eigentümer-Badge, WP Super Cache, Lang-Import – 1.0.22 + 1.0.23 LIVE

Details in `.claude/memory/` (project_varianten_muster, project_lang_import, project_woo_shop_checkliste).
- **1.0.22** (keine Migration): Bestand des Vaters beim Erzeugen von Varianten an eine Variante übergeben (Pflichtauswahl, `LagerService::bestandAufVarianteUebertragen`, Hinweis „Bestand übergeben“ im Tab Varianten); Massenaktion „🧬 Varianten-Muster übernehmen“ (`VariantenMusterService`, nur ergänzen, Kinder aktiv, Achsenpreis oder Unterschied Master-Kind); „Varianten mitkopieren“ beim Kopieren; lila Eigentümer-Badge + Feld „Gehört“ bei Artikel neu; Fix: Varianten/Kopien übernehmen partner_id. Live: ID-U-A71 Vater-Bestand per SQL entfernt.
- **WP Super Cache** auf SOW + Bio (508/Zeitüberschreitung beim Bestellabruf), Startseite 1,8 s → 0,08 s; gehört in jeden neuen Shop.
- **1.0.23 Lang-Yarns-Import** (Migr. 254 `import_ausschluss`): Artikelliste → „⬇ Lang-Import“ (`LangImportService`), Probelauf + Import je 20 Väter. Garne (HGrp 10, Vater + `LY-749-0003`) + deutsche Bücher (HGrp 30, Einzelartikel 10 %); Lief-Art.-Nr., EK (EP/kg × Knäuelgewicht), EAN, TARIC (8-stellig); Status 35/40/55/61 nicht importieren, vorhandene → Auslauf; VK nur bei neuen (= Lang-VP), keine UVP; neue aktiv ohne Shop; Väter abwählbar (bleibt gespeichert); Preisänderungen + EAN-Treffer markiert, CSV; Strecke nur noch für Garne aus der Liste (Import stellt Lieferant auf „nur markierte Artikel“).
- **Fix Varianten (1.0.23, Migr. 255):** `VariantenRepository::insertKindArtikel` speicherte nur 10 der ~25 Vater-Felder → Inhalt/Gewicht/Grundpreis/Texte/Maße/TARIC fehlten bei allen Generator-Kindern. Jetzt alle Felder; Migration füllt nur leere Kinderfelder vom Vater auf (Dev: 1.129).
- Nächste Migration **256**. **Nächste Schritte:** Lang-Import auf Live (DB-Sicherung, upload_max_filesize ≥ 10M), danach Kategorien + Shop für neue Lang-Artikel, Liste „nicht mehr in der Datei“ und EAN-Treffer ausbessern, Preisänderungen (548 Farben teurer auf Dev) prüfen.

## Commit Convention

```
feat:      New feature
fix:       Bug fix
chore:     Setup, configuration, dependencies
docs:      Documentation
refactor:  Refactoring without functional change
```

Example:
```
feat: Add bestand column to article list view
fix: Correct netto_vk calculation for 10% tax rate
docs: Update db schema in CLAUDE.md
```

## Business Context – MeaLana Specifics

- **Yarn (Garn)** is the core product – charge tracking essential for color consistency
- **Master/Child**: Article → many color variants
- **Multiple warehouses**: Retail store + trade show + storage
- **Base price (Grundpreis)**: Legally required in Austria (€/100g for yarn)
- **Tax rates**: Austria – 20% standard, 10% reduced
- **Future**: RKSV (Austrian cash register law), MOSS (EU VAT on online sales)
- **Multi-shop**: mealana.at, sockenwolle-online.at, bio-wolle.at, verschlusssache.at

## Tips for Contributors

1. **Before writing code**: Read the existing Service/Repository in the same module
2. **Validation always in Service**: Repository has no business logic
3. **Form repopulation**: Always use Session['fehler'] and Session['formdata']
4. **DB queries**: Every method should be easy to understand
5. **Charge is critical**: Yarn batches matter! Always preserve charge_status.
6. **Test locally**: XAMPP, http://localhost/mealana/, check browser console
7. **Soft delete**: Use aktiv = 0, never hard delete
8. **Error messages**: Helpful, customer-facing language (in German)

## References

- GitHub: https://github.com/Kindra2804/mealana-erp
- Requirements: docs/anforderungen.md
- Context: docs/kontext.md

## Update 2026-11-17: Bot-Abwehr SOW/Bio, Seitenleisten-Gruppen, Lang EAN-Umzug, Listen-Tempo – Paket 1.0.24 gebaut

- **Bot auf SOW:** ~20.000 alte JTL-Filteradressen (`__…__`, `?Sortierung=`) von 22.000 IPs → Prozess-Limit 40 → 508, auch für den ERP-Abgleich (ERP selbst: 26 Zugriffe/Tag). `shop/wp-snippets/jtl_filter_410.htaccess` ganz oben in die `.htaccess` (410 ohne PHP; einfache `X__Y` bleiben bei der 301 aus `sow_weiterleitungen_robots.php`). Auf SOW + Bio eingebaut; MeaLana beim Umzug.
- **Seitenleiste mit Gruppen** (`shell_top.php`: `['type' => 'gruppe', 'label', 'items']`, `<details>`, Zustand per localStorage `erp_sidebar_gruppen`): Artikel = Stammdaten / Preise / Preisschilder / Shop. Import-Knöpfe → `.actionbar-menue` „⬇ Import ▾“. Achtung: shell_top läuft im Scope der Seite – Hilfsvariablen dort mit `$sb…` benennen (hatte `$kinder` der Artikelseite überschrieben → Badge immer 2).
- **Kanalfarben** an Hausfarben: S1 #3F7CC0, S2 #3B6B52, S3 #C8574A, S4 #A47B52 (`.kc-sN`, neuer Shop braucht neue Klasse).
- **Lang-Import EAN-Umzug:** EAN-Treffer bei anderem LY-Garn (Vaternummer ≠ Lang-Vater) → Artikel wie in der Liste neu anlegen, EAN beim alten entfernen (Liste „⚑ EAN zieht um“). Fall LUSSO (LY-945) / MILLE COLORI BABY (LY-845), 9 Farben.
- **Artikelliste-Tempo:** „Keine EAN“ als vorberechnete ID-Liste (> 3 min → 0,8 s), Fehlbestand-Zähler fehlte `reserviert`, Kategoriebaum-Zähler gruppiert statt korreliert (1,6 → 0,6 s), `findKinderFuerListe` über ID-Liste statt OR über zwei Tabellen (0,9 → 0,05 s). Liste gesamt 3,6 → 2,1 s. Lehre: korrelierte Unterabfragen + OR über Tabellen kippen mit wachsender Datenmenge.
- Lagerübersicht: Charge-Status nur bei Charge/„nachzutragen“, sonst „–“. Bild-Vorschau Artikelliste `position:fixed` + shell.js.
- **Paket 1.0.24** gebaut (`D:\ERP\pakete\nahtlos-1.0.24.zip`, ohne Migration), Live-Einspielen offen; danach Lang-Import auf Live.

## Update 2026-11-18: Artikel löschen/deaktivieren, Fix 🗑️ Lieferanten-Zuordnung – 1.0.25 + 1.0.26 LIVE

- **Knöpfe in `artikel/detail.php`** (vorher ohne Funktion) → `artikel/status_setzen.php`: Deaktivieren/Aktivieren; **Löschen endgültig** (inkl. Woo-Produkt/-Variation, `WooCommerceClient::loescheProdukt/loescheVariation`), aber nur wenn nie benutzt (`ArtikelRepository::findLoeschSperren`: Bewegungen, Bestand ≠ 0, Aufträge, Rechnungen, Bons, Bestellungen, Inventur, Messe, Partner/Händler, Reservierungen, Kinder, fertige Schilder …), sonst blasser Knopf mit Grund. Bilder-Ordner wird mit gelöscht, Vater für den Shop markiert.
- **Inaktive Kinder** in der Artikelliste nur mit „Auch inaktive“, im Tab Varianten per Schalter „Auch inaktive (n)“.
- **Fix 🗑️ Tab Lieferanten:** rief `delete.php` mit der `artikel_lieferanten`-ID auf → deaktivierte fremden Artikel. Jetzt `artikel_lieferant_loeschen.php` (nur die Zuordnung). Live hatte noch keine Lieferanten → kein Schaden.
- Lehre: Python-Ersetzungen mit `\n` in JS/PHP-Strings erzeugen echte Zeilenumbrüche → JS kaputt; nach JS-Änderungen `node --check`.
- **Nächste Schritte (19.11.):** Jacky prüft, was von Dev nach Live übertragen werden soll (Lieferanten u.a.).

## Update 2026-11-21: Zahlungseingänge, Demo-Datenbank online, Teaser-Webseite (Entwurf), neuer Logo-Untertitel

- **Verkauf → Zahlungseingänge** (`auftraege/zahlungseingaenge.php`, `js/zahlungseingaenge.js`): offene Zahlungen Zeile für Zeile aus dem Kontoauszug buchen (Bank/PayPal, Datum, Betrag), Suche nach Betrag, Enter bucht; nutzt `zahlung_buchen.php`, 8 s „Rückgängig“. Menü-Badge, beide Handbücher, Notiz 1.0.28. Schritt 2 (Sparkasse-CSV) später. Offen: Klicktest Babsi, Live mit 1.0.28.
- **Demo-Modus** (`src/core/Demo.php`, Schalter `config/demo.php`, gitignored): gesperrte Seiten, keine Mails/Shop/BFR/Paperless/Newsletter-Verbindungen, Demo-Banner, Login demo/demo, eigenes Session-Cookie, Demo-Kasse fest auf K1 ohne Arbeitsplatz-Abfrage.
- **Demo-Generator** `erp/scripts/demo/` (Garnstube Muster GmbH, Wolle + Stoffe, 12 Monate Verlauf, fester Zufallssamen, Datumswerte relativ zu heute). **Ohne Cron:** `Demo::frischHalten()` baut beim ersten Aufruf des Tages im Hintergrund neu (Warteseite 503) und holt danach höchstens alle 10 min Verkäufe nach.
- **Online:** https://nahtlos.indranet.at/demo/ (World4You, `web/nahtlos/erp` per .htaccess gesperrt, `demo` → Symlink auf `erp/public`). Werkzeuge: `tools/demo/lokal_aktualisieren.ps1`, `tools/demo/webspace_aktualisieren.py [--erzeugen]` (nur Code, keine echten Daten), README dort.
- **Linux-Fix:** `src/core/Database.php` + `Logger.php` Groß/Kleinschreibung vereinheitlicht. Kassenkopf zeigt Firmenname statt „MeaLana · Kasse“.
- **Teaser-Webseite** `website/` (index, impressum, datenschutz) als Entwurf unter https://nahtlos.indranet.at/entwurf/ (noindex). MeaLana wird nicht genannt. Offen nächste Woche: Rest Impressum (Gegenstand, UID, Behörde, Kammer), Entscheidung Kleinunternehmer → Preistext, dann vom Entwurf ins Wurzelverzeichnis.
- **RKSV-Hinweis:** Online-Kasse signiert serverseitig über `kassen.bfr_url` im Geschäftsnetz → NAHTLOS muss im selben Netz laufen (Windows oder Linux) oder per VPN verbunden sein; reiner Webspace nur ohne Kasse. Steht auf der Webseite und in `docs/installation.md` Abschnitt 13.
- **Logo:** Untertitel jetzt „ERP für Wolle, Stoff & Handarbeit“ (`img/nahtlos.png`, groß + Druck); klein ohne Untertitel `img/nahtlos_ohne_untertitel.png` (Kasse, Packplatz). Für großen Druck fehlt eine Vektorfassung (Babsis Quelldatei).
- **Offener Befund:** Statistik „Topseller nach Menge“ zählt Meterware in cm.
- **Regel:** Neue Seiten/Funktionen → Demo-Generator + Webseite nachziehen (Kleinigkeiten nicht).
