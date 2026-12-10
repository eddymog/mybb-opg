# DATABASE.md: One Piece Gaiden Schema Reference

Generated from `rovddqmy_op.sql` (phpMyAdmin dump, MySQL 5.7.44, 2026-03-25), plus the tables and columns added later by the migrations in `docs/*.sql` (see "Tables Added by Migrations" and "Columns Added or Changed by Migrations"). The production database can be ahead of both: when in doubt, check the real schema read-only.

## Overview

- **Database:** `rovddqmy_op`
- **Engine:** MySQL 5.7 via MySQLi
- **Table prefix:** `mybb_` (standard MyBB) + `mybb_op_` (custom game)
- **Encoding:** utf8 / utf8mb4
- **Total tables:** ~150 (MyBB core, 72 custom game tables in the dump, and about 33 more from migrations)

## Database Triggers

Two AFTER UPDATE triggers exist:

1. **`u_fichas_triggers`** on `mybb_op_fichas`: On every UPDATE, inserts a full snapshot of key character fields (stats, currencies, skills, haki, death status) into `mybb_audit_op_fichas`. This is the primary audit mechanism for character data changes.

2. **`u_users_triggers`** on `mybb_users`: When `newpoints` changes, inserts a row into `mybb_audit_users` with `uid`, `username`, and the new `newpoints` value.

---

## Custom Game Tables

All prefixed with `mybb_op_`. Primary key is the first column listed in the PK row for each table.

### Character System

#### `mybb_op_fichas`: Main character sheet (1 per user)
PK: `fid` (= user's `uid`, one character per account)

| Column | Type | Default | Description |
|--------|------|---------|-------------|
| `fid` | int(10) | - | Character/user ID |
| `nombre` | varchar(50) | - | Character name |
| `apodo` | varchar(50) | - | Nickname/alias |
| `faccion` | varchar(20) | - | Faction (Pirata, Marina, Civil, etc.) |
| `raza` | varchar(20) | - | Race |
| `edad` | int(2) | - | Age |
| `altura` | int(4) | - | Height |
| `peso` | int(5) | - | Weight |
| `sexo` | varchar(20) | - | Gender |
| `temporada` | varchar(255) | `''` | Season created |
| `dia` | int(10) | `0` | In-game day |
| **Stats** | | | |
| `puntos_estadistica` | int(11) | `60` | Unspent stat points |
| `nivel` | int(11) | `1` | Character level |
| `limite_nivel` | int(20) | `20` | Level cap |
| `fuerza` / `fuerza_pasiva` | int(3) | `0` | Strength (base / passive bonus) |
| `resistencia` / `resistencia_pasiva` | int(3) | `0` | Resistance |
| `destreza` / `destreza_pasiva` | int(3) | `0` | Dexterity |
| `voluntad` / `voluntad_pasiva` | int(3) | `0` | Willpower |
| `punteria` / `punteria_pasiva` | int(3) | `0` | Accuracy |
| `agilidad` / `agilidad_pasiva` | int(3) | `0` | Agility |
| `reflejos` / `reflejos_pasiva` | int(3) | `0` | Reflexes |
| `control_akuma` / `control_akuma_pasiva` | int(3) | `0` | Devil Fruit control |
| **Resources** | | | |
| `vitalidad` / `vitalidad_pasiva` | int(11) | `0` | HP |
| `energia` / `energia_pasiva` | int(11) | `0` | Energy |
| `haki` / `haki_pasiva` | int(11) | `0` | Haki points |
| **Currency** | | | |
| `berries` | int(11) | `0` | Primary currency |
| `nika` | int(11) | `0` | Premium currency |
| `kuro` | int(10) | `0` | Shop currency |
| `puntos_oficio` | int(10) | `0` | Craft skill points |
| **Narrative** | | | |
| `apariencia` | mediumtext | - | Appearance description |
| `personalidad` | mediumtext | - | Personality description |
| `historia` | mediumtext | - | Backstory |
| `rasgos_positivos` | text | - | Positive traits |
| `rasgos_negativos` | text | - | Negative traits |
| `extra` | text | - | Extra info |
| `frase` | text | - | Character quote |
| `notas` | text | - | Staff notes |
| **Reputation** | | | |
| `reputacion` | int(11) | `0` | Net reputation |
| `reputacion_positiva` | int(11) | `0` | Positive reputation |
| `reputacion_negativa` | int(11) | `0` | Negative reputation |
| `reputacion2` / `_positiva2` / `_negativa2` | int(11) | `0` | Secondary reputation track |
| `rango` | varchar(255) | `'Novato'` | Rank title |
| `fama` | varchar(255) | `'Desconocido'` | Fame level |
| `wanted` | int(10) | `0` | Wanted poster value |
| `wanted_repu` | int(11) | `0` | Reputation-based wanted |
| **Combat Skills (JSON)** | | | |
| `belicas` | json | `null` | Combat mastery tree (JSON object) |
| `oficios` | json | `null` | Trade skill tree (JSON object) |
| `estilos` | json | `null` | Combat styles (JSON) |
| `elementos` | json | `null` | Elemental affinities |
| `equipamiento` | json | `null` | Equipped items |
| `belica1`–`belica12` | varchar(255) | `''` | Individual combat discipline slots |
| `oficio1`, `oficio2` | varchar(255) | `''` | Trade skill names |
| `oficio1nivel`, `oficio2nivel` | int(10) | `1` / `0` | Trade skill levels |
| `oficio2exp` | int(11) | `0` | Secondary trade XP |
| `estilo1`–`estilo4` | varchar(255) | `'bloqueado'` | Combat style slots |
| **Devil Fruit & Haki** | | | |
| `akuma` | varchar(255) | `''` | Devil Fruit ID |
| `akuma_subnombre` | varchar(255) | `''` | Devil Fruit sub-name |
| `dominio_akuma` | varchar(255) | `'0'` | Devil Fruit mastery level |
| `hao` | int(5) | `-1` | Haoshoku haki (-1=not awakened) |
| `hao_chance` | int(5) | `1` | Hao awakening chance |
| `kenbun` | int(5) | `0` | Kenbunshoku haki level |
| `buso` | int(5) | `0` | Busoshoku haki level |
| `sangre` | varchar(255) | - | Blood type |
| **Visual** | | | |
| `avatar1`–`avatar4` | varchar(255) | default images | Character portrait images |
| `banner` | text | - | Profile banner |
| `fisico_de_pj` | varchar(255) | - | Physical reference (anime character) |
| `origen_de_pj` | varchar(255) | - | Character origin/series |
| `banda_sonora` | varchar(500) | `''` | Soundtrack URL |
| `fx` | varchar(255) | `''` | Visual effects |
| **Meta** | | | |
| `aprobada_por` | varchar(20) | `'sin_aprobar'` | Approval status / staff name |
| `muerto` | int(10) | `0` | Death flag (0=alive) |
| `tiempo_creacion` | timestamp | CURRENT_TIMESTAMP | Creation timestamp |
| `espacios` | int(100) | `0` | Inventory space |
| `equipamiento_espacio` | int(11) | `5` | Equipment slots |
| `implantes` | text | - | Implants |
| `ranuras` | varchar(255) | `'0 / 6'` | Slot count string |
| `camino` | varchar(255) | `''` | Progression path |
| `secret1` | int(11) | `0` | Has secret identity |
| `cronologia` | varchar(255) | `''` | Timeline reference |
| `como_nos_conociste` | varchar(255) | - | How player found forum |
| `orientacion` | varchar(255) | - | Character orientation |
| **Adventure & Narrator** | | | |
| `aventurasActivas` | int(10) unsigned | `0` | Active adventures count |
| `slotAventuras` | int(10) unsigned | `3` | Max adventure slots |
| `expNarradorMensualActual` | int(11) | - | Monthly narrator XP (max 675) |
| `nivelnarrador` | varchar(80) | `'Aprendiz'` | Narrator rank |
| `rango_inframundo` | varchar(255) | `''` | Underworld rank |
| `movidoInframundo` | bigint(20) | `0` | Underworld transfer timestamp |
| `wantedGuardado` | varchar(255) | `''` | Saved wanted value |

#### `mybb_op_fichas_secret`: Secret alternate identity
PK: `id` (auto-increment)

| Column | Type | Default | Description |
|--------|------|---------|-------------|
| `id` | int(10) | - | Auto-increment ID |
| `secret_number` | int(10) | `1` | Secret identity number |
| `fid` | int(10) | - | Owner character ID |
| `nombre` | varchar(50) | `'Sin Nombre'` | Secret name |
| `apodo` | varchar(50) | `''` | Secret alias |
| `faccion` | varchar(20) | `'Civil'` | Secret faction |
| `apariencia` | mediumtext | - | Appearance |
| `personalidad` | mediumtext | - | Personality |
| `historia` | mediumtext | - | Backstory |
| `extra` | text | - | Extra info |
| `rango` | varchar(255) | `'Novato'` | Secret rank |
| `avatar1`, `avatar2` | varchar(255) | default images | Portrait images |
| `es_visible` | int(11) | `0` | Visibility toggle |

#### `mybb_op_fichas_guardar`: Saved character creation drafts
PK: `fid`

Stores in-progress character creation form data (nombre, apodo, raza, faccion, apariencia, personalidad, historia, etc.) so users can save and resume later.

#### `mybb_op_fichas_audit`: Full character snapshot audit (trigger-populated)
PK: `audit_id`  |  Indexes: `idx_fid`, `idx_changed_at`

Complete mirror of `mybb_op_fichas` columns, written by the `u_fichas_triggers` trigger on every UPDATE. Includes `changed_at` timestamp.

#### `mybb_audit_op_fichas`: Lightweight character stats audit (trigger-populated)
PK: `id`

Subset of character fields (stats, currencies, skills, haki, death status) with a `Fecha` timestamp. Also populated by the `u_fichas_triggers` trigger.

---

### Items & Inventory

#### `mybb_op_objetos`: Item/object definitions (master catalog)
PK: `id`  |  Unique: none (uses `objeto_id` as logical key)

| Column | Type | Default | Description |
|--------|------|---------|-------------|
| `id` | int(10) | - | Auto-increment |
| `objeto_id` | varchar(255) | - | Logical ID (e.g., `"Katana"`, `"Katana-123-1"` for custom) |
| `categoria` | text | - | Category |
| `subcategoria` | text | - | Subcategory |
| `nombre` | text | - | Display name |
| `tier` | int(10) | `0` | Power tier (0–5) |
| `berries` | int(11) | `0` | Price in berries |
| `dano` | text | - | Damage value |
| `bloqueo` | text | - | Block value |
| `efecto` | text | - | Effect description |
| `alcance` | text | - | Range |
| `espacios` | int(10) | `0` | Inventory slots consumed |
| `imagen` | text | - | Item image URL |
| `imagen_avatar` | text | - | Avatar-size image |
| `imagen_id` | int(10) | `0` | Image ID reference |
| `cantidadMaxima` | int(4) | `1` | Max stack size |
| `exclusivo` | tinyint(1) | `0` | Shop exclusive |
| `invisible` | int(11) | `0` | Hidden from item list |
| `desbloquear` | int(20) | `10000` | Unlock cost |
| `desbloqueado` | int(10) | `1` | Unlocked status |
| `oficio` | varchar(255) | `''` | Required trade skill |
| `nivel` | int(10) | `0` | Required craft level |
| `tiempo_creacion` | int(100) | `10000` | Craft time (seconds) |
| `requisitos` | text | - | Requirements to use the item (not craft materials) |
| `escalado` | text | - | Stat scaling |
| `editable` | int(10) | `0` | User can customize |
| `custom` | int(10) | `0` | User-created item flag |
| `descripcion` | text | - | Description |
| `comerciable` | int(1) | `0` | Tradeable flag |
| `crafteo_usuarios` | varchar(255) | `''` | User crafting data |
| `negro` | int(10) | `0` | Available on black market |
| `negro_berries` | int(100) | `9999999` | Black market price |
| `fusion_tipo` | varchar(255) | `''` | Fusion type |
| `engastes` | int(10) | `0` | Gem socket count |
| `berriesCrafteo` | bigint(20) | `0` | Craft berry cost |
| `fecha_creacion` | timestamp | CURRENT_TIMESTAMP | When item was defined |

Indexes: `idx_objeto_id` on `objeto_id` (added 2026-12-10 for the item history page).

#### `mybb_op_inventario`: User inventory
PK: `id`  |  Unique: `(objeto_id, uid)`

| Column | Type | Default | Description |
|--------|------|---------|-------------|
| `id` | int(3) | - | Auto-increment |
| `objeto_id` | varchar(255) | - | Item ID (references `mybb_op_objetos.objeto_id`) |
| `uid` | int(10) | - | Owner user ID |
| `cantidad` | int(10) | - | Quantity |
| `tiempo` | timestamp | CURRENT_TIMESTAMP | Last updated |
| `imagen` | varchar(500) | `''` | Custom image override |
| `apodo` | varchar(255) | `''` | Custom name |
| `autor` | varchar(255) | `''` | Crafter name |
| `autor_uid` | varchar(255) | `''` | Crafter UID |
| `oficios` | json | `null` | Trade skill bonuses |
| `especial` | int(10) | `0` | Special item flag |
| `editado` | int(10) | `0` | Has been customized |
| `usado` | int(11) | `0` | Used/consumed flag |
| `vendidoReciente` | timestamp(6) | `0000...` | Recent sale timestamp |

#### `mybb_op_inventario_crafteo`: Crafting recipe unlocks
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `objeto_id` | varchar(255) | Item ID |
| `nombre` | varchar(255) | Item name |
| `uid` | int(10) | User ID |
| `desbloqueado` | int(10) | Unlock status |

#### `mybb_op_equipamiento_personaje`: Combat equipment snapshots
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `tid` | int(5) | Thread ID (combat thread) |
| `pid` | int(5) | Post ID |
| `uid` | int(10) | User ID |
| `equipamiento` | json | Equipment loadout (JSON) |
| `fecha` | timestamp | When snapshot was taken |

#### `mybb_op_cambioid`: Object ID migration/rename table
PK: `id`

Same schema as `mybb_op_objetos`. Used for bulk ID changes on items.

#### `mybb_Objetos_Inframundo`: Underworld auction house
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `objeto_id` | varchar(255) | Item being auctioned |
| `vendedor_uid` | int(11) | Seller |
| `ultimo_ofertante_uid` | int(11) | Last bidder |
| `comprador_uid` | int(11) | Buyer (after sale) |
| `precio_minimo` | int(11) | Starting price |
| `precio_actual` | int(11) | Current bid |
| `precio_compra` | int(11) | Buy-now price |
| `fecha_final_subasta` | datetime | Auction end time |
| `estado` | enum | `'activa'`, `'vendida'`, `'cancelada'`, `'finalizada_sin_venta'` |
| `cantidad` | int(11) | Quantity |

---

### Techniques & Combat

#### `mybb_op_tecnicas`: Technique definitions
PK: `tid` (string ID, e.g., `"DCO001"`, `"T001"`)

| Column | Type | Description |
|--------|------|-------------|
| `tid` | varchar(255) | Technique ID |
| `nombre` | varchar(255) | Name |
| `estilo` | varchar(255) | Combat style |
| `clase` | varchar(255) | Class/type |
| `tier` | varchar(255) | Power tier |
| `rama` | varchar(255) | Skill tree branch |
| `tipo` | varchar(255) | Type (attack, defense, etc.) |
| `exclusiva` | tinyint(1) | Exclusive technique |
| `energia` | varchar(255) | Energy cost |
| `energia_turno` | varchar(255) | Energy per turn |
| `haki` | varchar(255) | Haki cost |
| `haki_turno` | varchar(255) | Haki per turn |
| `enfriamiento` | varchar(255) | Cooldown |
| `efectos` | varchar(511) | Effects description |
| `requisitos` | varchar(255) | Requirements |
| `descripcion` | mediumtext | Full description |

#### `mybb_op_tec_aprendidas`: Learned techniques
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `tid` | varchar(255) | Technique ID |
| `uid` | int(3) | User who learned it |
| `tiempo` | timestamp | When learned |

#### `mybb_op_tec_para_aprender`: Pending technique queue (staff-granted)
PK: `id`

Same schema as `tec_aprendidas`. Techniques queued for learning.

#### `mybb_op_tecnicas_usuarios`: Active technique training queue
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `tid` | varchar(255) | Technique being trained |
| `uid` | int(3) | User ID |
| `nombre` | varchar(100) | User name |
| `tiempo_iniciado` | int(100) | Unix timestamp started |
| `tiempo_finaliza` | int(100) | Unix timestamp completion |
| `duracion` | int(100) | Duration in seconds |
| `costo_pr` | int(100) | Stat point cost |
| `recompensa` | int(100) | Stat point reward |

#### `mybb_op_tecnicas_mantenidas`: Active sustained techniques in combat
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(11) | User ID |
| `tid` | int(11) | Thread ID |
| `tecnica_id` | varchar(100) | Technique ID |
| `pid_inicio` | int(11) | Post ID where activated |
| `turnos` | int(11) | Turns active (default 1) |
| `activa` | tinyint(1) | Currently active |

#### `mybb_op_thread_personaje`: Combat thread stat snapshots
PK: `id`

Stores character stats at the moment they enter a combat thread. All 8 base stats + passives + resources + level.

| Column | Type | Description |
|--------|------|-------------|
| `tid` | int(5) | Thread ID |
| `pid` | int(5) | Post ID |
| `uid` | int(10) | User ID |
| `fuerza`…`control_akuma` | int(3) | Base stats snapshot |
| `*_pasiva` | int(3) | Passive bonus snapshot |
| `vitalidad`, `energia`, `haki` | int(5) | Resource snapshot |
| `nombre` | text | Character name |
| `nivel` | int(11) | Level at time of entry |

#### `mybb_op_dados`: Dice roll history
PK: `did`

| Column | Type | Description |
|--------|------|-------------|
| `tid` | int(11) | Thread ID |
| `pid` | int(11) | Post ID |
| `uid` | int(11) | Roller user ID |
| `dado_counter` | int(11) | Roll index within post |
| `dado_content` | text | Roll result content (HTML) |

---

### Devil Fruits & Powers

#### `mybb_op_akumas`: Devil Fruit definitions
PK: `akuma_id` (string, e.g., `"gomu"`)

| Column | Type | Default | Description |
|--------|------|---------|-------------|
| `akuma_id` | varchar(20) | - | Fruit ID |
| `nombre` | varchar(50) | - | Fruit name |
| `subnombre` | varchar(50) | - | Sub-name |
| `categoria` | varchar(100) | - | Category (Paramecia, Zoan, Logia) |
| `tier` | int(5) | - | Power tier |
| `descripcion` | text | - | Description |
| `uid` | varchar(20) | `'1'` | Owner user ID |
| `es_npc` | varchar(255) | `'0'` | NPC-owned flag |
| `es_oculta` | varchar(255) | `'0'` | Hidden from registry |
| `ocupada` | tinyint(1) | `0` | Currently assigned |
| `imagen` | varchar(255) | mystery image | Fruit image |
| `detalles` | text | - | Extra details |
| `dominio1`–`dominio3` | text | - | Mastery level descriptions |
| `pasiva1`–`pasiva3` | text | - | Passive ability descriptions |
| `reservas` | varchar(255) | `''` | Reservation UIDs |
| `reservasFecha` | varchar(255) | `''` | Reservation dates |

#### `mybb_op_virtudes`: Virtue/defect definitions
PK: `virtud_id` (string, e.g., `"V001"`, `"D024"`)

| Column | Type | Description |
|--------|------|-------------|
| `virtud_id` | varchar(30) | Virtue/defect ID |
| `nombre` | varchar(50) | Name |
| `puntos` | int(5) | Point cost (positive=virtue, negative=defect) |
| `requisito` | tinyint(1) | Is a prerequisite |
| `descripcion` | text | Description |

#### `mybb_op_virtudes_usuarios`: User virtues/defects
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `virtud_id` | varchar(255) | Virtue/defect ID |
| `uid` | int(3) | User ID |

---

### NPCs & Companions

#### `mybb_op_npcs`: NPC definitions
PK: `npc_id` (string)

Full character sheet for NPCs including: name, faction, race, all 8 stats + resources, appearance/personality/history, combat styles (`belica1`–`belica8`, `estilo1`–`estilo4`), trades (`oficio1`, `oficio2`), haki (`buso`, `kenbun`, `haoshoku`), and a `info` JSON field. Stores `etiqueta` (label) and `reputacion`.

#### `mybb_op_npcs_usuarios`: User-owned NPC companions
PK: `id`

Same structure as `mybb_op_mascotas` (below). Links an NPC to a user with custom combat/trade skills.

#### `mybb_op_mascotas`: Pet/companion records
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `npc_id` | varchar(50) | NPC template ID |
| `nombre` | varchar(50) | Pet name |
| `avatar1` | varchar(255) | Image |
| `usuario` | varchar(255) | Owner username |
| `etiqueta` | varchar(255) | Tag/label |
| `estilo1`–`estilo4` | varchar(255) | Combat styles |
| `belica1`–`belica8` | varchar(255) | Combat disciplines |
| `belicas`, `oficios`, `estilos` | text | JSON-ish skill data |
| `oficio1`, `oficio2` | varchar(255) | Trade skills |

---

### Economy & Trading

#### `mybb_op_intercambios`: Player-to-player trades
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` / `nombre` / `faccion` | - | Sender |
| `r_uid` / `r_nombre` / `r_faccion` | - | Receiver |
| `tid` | int(10) | Thread where trade occurred |
| `objetos` | varchar(255) | Item IDs transferred |
| `objetos_nombre` | varchar(1000) | Item names |
| `razon` | text | Trade reason |
| `dinero` | int(100) | Berries transferred |
| `timestamp` | int(100) | Unix timestamp |

#### `mybb_op_kuros`: Kuro shop catalog
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `objeto_id` | varchar(255) | Item ID |
| `nombre` | text | Item name |
| `berries` | int(11) | Kuro price |
| `cantidadMaxima` | int(4) | Max purchase |
| `exclusivo` | tinyint(1) | Exclusive item |

#### `mybb_op_codigos_admin`: Promotional codes (admin-created)
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `codigo` | varchar(255) | Code string |
| `expiracion_codigo` | int(100) | Expiry timestamp |
| `duracion` | int(100) | Duration |
| `categoria` | varchar(100) | Reward category |
| `uso_unico` | tinyint(1) | Single-use code |
| `usado` | tinyint(1) | Already redeemed |

#### `mybb_op_codigos_usuarios`: Redeemed codes per user
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(3) | User ID |
| `codigo` | varchar(100) | Code redeemed |
| `categoria` | varchar(100) | Reward category |
| `expiracion` | int(100) | Expiry |

#### `mybb_op_recompensas_usuarios`: Seasonal reward tracking
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(11) | User ID |
| `nombre` | varchar(255) | Username |
| `dia` | int(11) | In-game day |
| `season` | int(11) | Season number |
| `tiempo` | int(11) | Claim timestamp |

---

### Training & Progression (Time-Gated)

All training tables use `timestamp_end` (Unix timestamp) for completion time.

#### `mybb_op_entrenamientos_usuarios`: Stat training queue
PK: `id`  |  Unique: `uid` (one active training per user)

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(3) | User ID |
| `nombre` | varchar(100) | Username |
| `timestamp_end` | int(100) | Completion time |
| `duracion` | int(100) | Duration in seconds |
| `costo_pr` | int(100) | Stat point cost |
| `recompensa` | int(100) | Stat point reward |

#### `mybb_op_crafteo_usuarios`: Player crafting queue
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(3) | User ID |
| `objeto_id` | varchar(100) | Item being crafted |
| `nombre` | varchar(100) | Item name |
| `material_id` | varchar(255) | Material used |
| `timestamp_end` | int(100) | Completion time |
| `duracion` | int(100) | Duration |
| `costo` | int(100) | Berry cost |

#### `mybb_op_crafteo_npcs`: NPC crafting queue
PK: `id`  |  Indexes: `uid`, `npc_id`

Same as `crafteo_usuarios` but for NPC-initiated crafting. Adds `npc_id` field.

#### `mybb_op_creacion_usuarios`: Item creation queue (ticket-based)
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(3) | User ID |
| `ticket` | varchar(100) | Creation ticket ID |
| `nombre_ticket` | varchar(100) | Ticket name |
| `timestamp_end` | int(100) | Completion time |
| `duracion` | int(100) | Duration |
| `nikas_costo` | int(100) | Nika cost |

#### `mybb_op_oficios_usuarios`: Trade skill training queue
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(3) | User ID |
| `oficio` | varchar(100) | Trade skill name |
| `timestamp_end` | int(100) | Completion time |
| `duracion` | int(100) | Duration |
| `experiencia` | int(100) | XP reward |

#### `mybb_op_experiencia_limite`: Weekly XP caps
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(10) | User ID |
| `semana` | int(10) | Week number |
| `experiencia_semanal` | float | XP earned this week |

---

### World & Travel

#### `mybb_op_islas`: Island definitions
PK: `isla_id` (string)

| Column | Type | Description |
|--------|------|-------------|
| `isla_id` | varchar(50) | Island ID |
| `nombre` | varchar(50) | Island name |
| `gobierno` | text | Government type |
| `faccion` | text | Controlling faction |
| `comercio` | text | Commerce info |
| `tamano` | text | Size |
| `zonas` | text | Zones/areas |
| `habitantes` | text | Inhabitants |
| `facilities` | text | Conqueror-built structures |

#### `mybb_op_isla_eventos`: Island historical events
PK: `evento_id`  |  Indexes: `isla_id`, `staff_uid`, `(ano, estacion, dia)`

| Column | Type | Description |
|--------|------|-------------|
| `isla_id` | int(10) unsigned | Island ID (forum fid) |
| `titulo` | varchar(255) | Event title |
| `descripcion` | text | Event description |
| `ano` | int(11) | In-game year |
| `estacion` | enum | `'Primavera'`, `'Verano'`, `'Otoño'`, `'Invierno'` |
| `dia` | tinyint(2) | Day of season (1–90) |
| `staff_uid` | int(10) | Staff who created event |

#### `mybb_op_viajes`: Travel/sailing records
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid_viaje` | int(10) | Travel organizer |
| `nombre` | varchar(50) | Organizer name |
| `mar` | varchar(50) | Sea/ocean |
| `partida` | varchar(1000) | Departure location |
| `llegada` | varchar(50) | Destination |
| `dificultad` | varchar(1000) | Difficulty data |
| `modificador` | varchar(50) | Difficulty modifier |
| `horas` | text | Travel hours |
| `temporada` | varchar(255) | Season |
| `fecha_salida` / `fecha_llegada` | varchar(255) | Departure/arrival dates |
| `viajeros` | varchar(1000) | Comma-separated traveler UIDs |
| `log` | text | Travel event log |
| `postViaje` | text | Post-travel narrative |
| `dado_naval` | int(11) | Naval event die roll (-1=none) |

#### `mybb_op_barcos`: Ship definitions
PK: `barco_id` (string)

| Column | Type | Description |
|--------|------|-------------|
| `barco_id` | varchar(80) | Ship ID |
| `nombre_barco` | varchar(80) | Ship name |
| `vitalidad` | int(11) | Hull HP |
| `espacios` | int(11) | Cargo slots |
| `velocidad` | int(11) | Speed |
| `tiempo_viaje` | int(11) | Travel time modifier |
| `resistencia` | int(11) | Armor |
| `espacios_mejora` | int(11) | Upgrade slots |
| `ruputura` | int(11) | Break threshold |

#### `mybb_op_razas`: Race definitions
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `nombre` | varchar(255) | Race name |
| `descripcion` | text | Description |
| `caracteristicas` | text | Racial traits |

#### `mybb_op_mapa_posiciones`: Interactive map positions
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `tid` | int(10) | Thread ID |
| `uid` | int(10) | User ID |
| `fid` | int(10) | Forum ID |
| `x_percent` | decimal(6,3) | X position (%) |
| `y_percent` | decimal(6,3) | Y position (%) |

---

### Gacha / Roll Systems

#### `mybb_op_tirada_akumas`: Devil Fruit gacha results
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(10) | User ID |
| `nombre` | varchar(20) | Username |
| `tier` | int(10) | Fruit tier rolled |
| `fruta` | varchar(200) | Fruit name |
| `subnombre` | varchar(200) | Fruit sub-name |
| `real` | int(10) | Was it a real fruit (vs. fake) |

#### `mybb_op_tirada_cofre`: Chest gacha results
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid`, `nombre` | - | User |
| `tier` | varchar(200) | Chest tier |
| `objeto` | varchar(200) | Item won |
| `objeto_id` | varchar(200) | Item ID |
| `cofre_random` | varchar(255) | Random seed |

#### `mybb_op_tirada_haki`: Haki awakening roll results
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid`, `nombre` | - | User |
| `haki` | varchar(200) | Haki type |
| `subnombre` | varchar(200) | Haki sub-type |
| `real` | int(10) | Success flag |

#### `mybb_op_tirada_rey`: Haoshoku (King) roll results
PK: `id`

Same as `tirada_haki` plus `tirada_random` (varchar, default `'21'`).

#### `mybb_op_tiradanaval`: Naval encounter rolls (in-thread)
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `tid` | int(11) | Thread ID |
| `pid` | int(11) | Post ID |
| `uid` | int(11) | Roller |
| `counter` | int(11) | Roll index |
| `content` | text | Roll result HTML |

#### `mybb_op_cofres`: Chest loot tables
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `cofre_id` | varchar(255) | Chest type ID |
| `objeto_id` | varchar(255) | Possible item |
| `nombre` | varchar(255) | Item name |
| `tipo` | varchar(255) | Item type |
| `peso` | int(11) | Drop weight (probability) |
| `cantidad` | int(11) | Quantity awarded |

---

### Adventures & Missions

#### `mybb_op_peticionAventuras`: Adventure requests
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(10) | Requesting user |
| `narrador_uid` / `narrador_fid` / `narrador_nombre` | - | Assigned narrator |
| `tier_seleccionado` | tinyint(3) | Adventure tier |
| `nivel_promedio` | tinyint(3) | Average party level |
| `num_jugadores` | tinyint(3) | Player count |
| `dificultad_texto` | varchar(20) | Difficulty label |
| `dificultad_color` | varchar(7) | Difficulty color hex |
| `ratio_poder` | decimal(10,4) | Power ratio |
| `jugadores_json` | mediumtext | Player list (JSON) |
| `enemigos_json` | mediumtext | Enemy list (JSON) |
| `detalles_json` | mediumtext | Extra details (JSON) |
| `estado` | int(10) | Status: 0=created, 1=approved, 2=denied, 3=finished, 4=pending narrator, 5=deletion request |
| `aventura_url` | varchar(255) | Thread URL |
| `inframundo` | tinyint(1) | Underworld adventure flag |
| `isla_fid` | smallint(5) | Island (direct child forum of 15..18) |
| `dia` | tinyint(3) | In-game day 1..90 (Verano 725) |
| `motivo_denegacion` | varchar(500) | Reason for a denial (required to deny) |
| `idea_narrador` | varchar(500) | Creator's idea when there is no narrator yet |
| `motivo_renuncia` | varchar(500) | Reason the previous narrator left |
| `editado_at` | int(10) | Last edit by the creator |

Created by `op/tablon_de_aventuras.php`, managed in `op/staff/consola_aventuras.php`. `tier_seleccionado` (1..10) is chosen when the request is created. Migration: `docs/aventuras_migration.sql`.

#### `mybb_op_peticionAventuras_meta`: Adventure request metadata
PK: `peticion_id`

Staff notes, public comments, approval status (`'pendiente'`, `'aprobada'`, `'denegada'`).

#### `mybb_op_audit_aventuras`: Adventure request audit
PK: `id`. `peticion_id` (0 for narrator-offer actions), `uid`, `accion`, `detalle_json` (`antes`/`despues`), `fecha`.

#### `mybb_op_narradores_disponibles`: Narrator offers
PK: `uid`. `discord`, `mensaje` (max 200), `created_at`, `updated_at`. The row is the offer; it expires 30 days after `updated_at`.

#### `mybb_op_aventuras_entregas`: Narrator deliveries
PK: `id`; UNIQUE `peticion_id` and `tid_activo`. One delivery per request: `tid`, `tema_nombre`, `resumen`, `reputacion`, `estado` (`pendiente`, `rechazada`, `entregada`), frozen `tier`/`infra`/`ajustes_json` once payment starts, `intentos`, review and claim columns (`procesando_por`, `procesando_at`).

#### `mybb_op_aventuras_entregas_pagos`: Per-recipient payments
PK: `id`; UNIQUE (`entrega_id`, `uid`) guarantees a single payment per recipient. `rol`, `porcentaje`, `detalle_json` (calculation), `aplicado_at`, `xp_cantidad`, `xp_estado` (`pendiente`, `aplicando`, `aplicado`, `dudoso`).

#### `mybb_op_misiones_lista`: Mission catalog
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `cod` | int(100) | Unique mission code |
| `rango` | text | Required rank |
| `niv` | int(100) | Required level |
| `title` | text | Mission title |
| `descripcion` | text | Mission description |
| `ryos` | int(100) | Currency reward |
| `expt` | int(100) | XP reward |
| `time` | int(100) | Duration |
| `coste` | int(10) | Entry cost |

---

### BBCode & In-Thread Systems

#### `mybb_op_consumir`: Item consumption events (from `[consumir=ID]` BBCode)
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `tid` | int(11) | Thread ID |
| `pid` | int(11) | Post ID |
| `uid` | int(11) | User who consumed |
| `counter` | int(11) | Consumption index in post |
| `objeto_id` | varchar(255) | Item consumed |
| `content` | text | Display content |

#### `mybb_op_hide`: Hidden content blocks (from `[hide]` BBCode)
PK: `hid`

| Column | Type | Description |
|--------|------|-------------|
| `tid`, `pid`, `uid` | int | Thread, post, author |
| `hide_counter` | int(11) | Hide index in post |
| `show_hide` | int(1) | Visibility toggle |
| `hide_uids` | varchar(500) | UIDs that can see |
| `hide_content` | text | Hidden content |

#### `mybb_op_mantenidas_html`: Cached HTML for sustained techniques
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `pid` | int(11) | Post ID |
| `html_content` | text | Pre-rendered HTML |

---

### Social & Content

#### `mybb_op_likes`: Post like system
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `pid` | int(10) | Post ID |
| `tid`, `fid` | - | Thread/forum IDs |
| `uid`, `username` | - | Post author |
| `liked_by_uid`, `liked_by_username` | - | Who liked |
| `liked_by_timestamp` | timestamp | When liked |

#### `mybb_op_leidos`: Post read tracking
PK: `id`  |  Unique: `(pid, uid)`

Simple `pid` + `uid` join table.

#### `mybb_op_hentai`: Adult content preference
PK: `uid`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(10) | User ID |
| `enable_hentai` | tinyint(1) | Opt-in flag |

#### `mybb_op_sabiasque`: "Did you know?" facts
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `tipo` | int(3) | Fact type/category |
| `texto` | varchar(1000) | Fact text |
| `autor` | varchar(100) | Author |

#### `mybb_op_adviento_abiertos`: Advent calendar tracking
PK: `id`  |  Unique: `(uid, dia, anio)`

Tracks which advent calendar days each user has opened.

---

### Moderation & Notifications

#### `mybb_op_peticiones`: User requests/petitions
PK: `id`

| Column | Type | Description |
|--------|------|-------------|
| `uid` | int(11) | Requesting user |
| `nombre` | varchar(20) | Username |
| `categoria` | varchar(100) | Request category |
| `resumen` | varchar(255) | Summary |
| `descripcion` | text | Full description |
| `url` | varchar(255) | Related URL |
| `resuelto` | tinyint(1) | Resolved flag |
| `mod_uid` / `mod_nombre` | - | Assigned moderator |
| `atendidoPor` | varchar(255) | Handled by |
| `notasMod` | varchar(255) | Moderator notes |

#### `mybb_op_avisos`: System warnings/notifications
PK: `id`

Same structure as peticiones (uid, categoria, resumen, descripcion, url, resuelto, mod fields).

#### `mybb_op_avisosvpn`: VPN detection alerts
No PK (append-only)

| Column | Type | Description |
|--------|------|-------------|
| `usuario` | text | Username |
| `uid` | int(11) | User ID |
| `fechaConexion` | datetime | Connection time |
| `ip` | text | Detected IP |

---

### Audit & Logging Tables

All audit tables are append-only logs. Most have an auto-increment `id` PK and a timestamp column.

| Table | Tracks | Key Columns |
|-------|--------|-------------|
| `audit_general` | All major game actions | `uid`, `username`, `user_uid`, `categoria`, `log` |
| `audit_stats` | Stat point changes | `fid`, all 8 stats + `control_haki` + `control_akuma` |
| `audit_crafteo` | Crafting completions | `uid`, `nombre`, `log` |
| `audit_creacion` | Item creation completions | `uid`, `nombre`, `log` |
| `audit_entrenamientos` | Stat training completions | `fid`, `puntos_estadistica`, `pr` |
| `audit_entrenamiento_tecnicas` | Technique training | `fid`, `tid`, `tiempo_iniciado`, `tiempo_finaliza` |
| `audit_oficios` | Trade skill training | `fid`, `oficio`, `progreso`, `experiencia` |
| `audit_recompensas` | Reward distribution | `uid`, `dia`, `season`, `audit` |
| `audit_descripcion` | Character description edits | `fid`, `apariencia`, `personalidad`, `biografia` |
| `audit_consola_mod` | Moderator console actions. Item history entries start `log` with the mark `[CAMBIO_OBJETO] `; index `idx_hobj_log_tiempo` (`log(16)`, `tiempo`) | `staff`, `username`, `razon`, `log` |
| `audit_consola_tec` | Technique console actions | `staff`, `razon`, `log` |
| `audit_consola_tec_mod` | Technique modification | `staff`, `razon`, `log` |
| `auditoria_posts_ia` | AI-flagged posts | `pid`, `uid`, `mensaje_original`, `indicadores` |

---

### Key MyBB Core Tables (used by game system)

#### `mybb_users`: User accounts
PK: `uid`

Key game-relevant columns beyond standard MyBB:
- `newpoints` (decimal 16,2): Experience/role points (monitored by trigger)
- `avatar` / `avatar2` (varchar 200): Profile images
- `usergroup` (smallint): Primary group
- `additionalgroups` (varchar 200): Secondary groups (checked for roles: group 15 = narrator)
- `as_uid`, `as_share`, `as_shareuid`, `as_sec`, `as_privacy`, `as_buddyshare`, `as_secreason`: Account switcher plugin fields

#### `mybb_posts`: Forum posts
PK: `pid`

Key game-relevant columns:
- `faccionsecreta` (varchar 80): Secret faction override for this post (custom field)
- Standard: `tid`, `fid`, `uid`, `username`, `message`, `dateline`, `visible`

#### `mybb_threads`: Forum threads
PK: `tid`

Key game-relevant columns:
- `prefix` (smallint): Thread type: 3=Aventura, 10=MT, 1=Común, 6=Evento, 9=Autonarrada, 14=Requerimiento
- `year` (varchar 255): In-game year
- `estacion` (varchar 255): In-game season
- `day` (varchar 255): In-game day

---

### Plugin Tables

#### `mybb_newpoints_*`: NewPoints currency plugin
- `mybb_newpoints_forumrules`: Per-forum point rules
- `mybb_newpoints_grouprules`: Per-group point rules
- `mybb_newpoints_log`: Point transaction log
- `mybb_newpoints_settings`: Plugin settings

#### `mybb_rtchat` / `mybb_rtchat_bans`: Real-time chat
- `mybb_rtchat`: Chat messages
- `mybb_rtchat_bans`: Chat bans

#### `mybb_rt_discord_webhooks` / `_logs`: Discord integration
- `mybb_rt_discord_webhooks`: Webhook configurations
- `mybb_rt_discord_webhooks_logs`: Webhook execution logs (stores Discord message_id, channel_id)

---

### Backup Tables

- `back_up_audit_recompensas`: Backup of reward audit data
- `back_up_recompensas`: Backup of reward tracking data

---

### Tables Added by Migrations (after the March 2026 dump)

These tables are not in `rovddqmy_op.sql`. They come from the idempotent migrations in `docs/*.sql`, which the user runs. Types and defaults are copied from the migration files; check the file for the exact definition. Tables already described elsewhere in this document are not repeated here.

#### `mybb_op_salario_faccion_repartos`
One idempotent summary row per Madrid salary week.
Migration: `docs/salario_faccion_automatico_migration.sql`  |  Engine: InnoDB
PK: `semana_inicio`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `semana_inicio` | date | - | Monday at the 06:00 Madrid boundary |
| `origen` | varchar(16) | - | `automatico` or `manual` |
| `ejecutor_uid` | int(11) | 0 | 0 for the scheduled task |
| `ejecutor` | varchar(100) | - |  |
| `estado` | varchar(16) | 'procesando' |  |
| `pagados` | int(11) | 0 |  |
| `total` | bigint(20) | 0 | Total berries granted |
| `created_at` | timestamp | CURRENT_TIMESTAMP |  |
| `completado_at` | timestamp | NULL | (nullable) |

Indexes: `estado`

#### `mybb_op_salario_faccion_pagos`
Per-character ledger for automatic and manual faction salary batches.
Migration: `docs/salario_faccion_automatico_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | bigint unsigned | auto |  |
| `semana_inicio` | date | - | Salary week |
| `fid` | int(11) | - | Character UID |
| `faccion` | varchar(30) | - | Snapshot at payment time |
| `rango` | varchar(255) | - | Snapshot at payment time |
| `monto` | int(11) | - | Berries granted |
| `saldo_antes` | int(11) | - |  |
| `saldo_despues` | int(11) | - |  |
| `origen` | varchar(16) | - | `automatico` or `manual` |
| `ejecutor_uid` | int(11) | 0 |  |
| `ejecutor` | varchar(100) | - |  |
| `created_at` | timestamp | CURRENT_TIMESTAMP |  |

Indexes: `unique semana_inicio, fid`; `fid`; `created_at`

#### `mybb_op_afiliados`
Affiliate and partner site links shown on the forum.
Migration: `docs/afiliados_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int(11) | auto |  |
| `tipo` | enum('hermano','grande','pequeno') | - |  |
| `nombre` | varchar(120) | - |  |
| `url` | varchar(255) | - |  |
| `imagen` | varchar(255) | - |  |
| `descripcion` | varchar(255) | NULL | (nullable) |
| `orden` | int(11) | '0' |  |
| `activo` | tinyint(1) | '1' |  |
| `agregado_por` | varchar(255) | '' |  |
| `tiempo` | timestamp | CURRENT_TIMESTAMP |  |

Indexes: `tipo, orden`; `ip, tiempo`

#### `mybb_op_afiliados_rate_limit`
IP rate limiting for affiliate submissions.
Migration: `docs/afiliados_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int(11) | auto |  |
| `ip` | varchar(45) | - |  |
| `tiempo` | timestamp | CURRENT_TIMESTAMP |  |

Indexes: `ip, tiempo`

#### `mybb_op_aventuras_autonarradas`
Self-narrated adventures: weekly slot, publication data and reward payment state.
Migration: `docs/aventuras_autonarradas_migration.sql`  |  Engine: InnoDB
PK: `peticion_id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `peticion_id` | int unsigned | - |  |
| `fid` | int unsigned | - |  |
| `semana_inicio` | int unsigned | - |  |
| `nivel_solicitud` | smallint unsigned | - |  |
| `tid` | int unsigned | - | (nullable) |
| `publicada_at` | int unsigned | - | (nullable) |
| `nivel_publicacion` | smallint unsigned | - | (nullable) |
| `palabras` | int unsigned | - | (nullable) |
| `reputacion` | enum('positiva','negativa') | - | (nullable) |
| `estado_pago` | enum('pendiente','aplicando','aplicado','dudoso') | 'pendiente' |  |
| `xp_aplicada` | tinyint(1) | 0 |  |
| `nikas_aplicadas` | tinyint(1) | 0 |  |
| `reputacion_aplicada` | tinyint(1) | 0 |  |
| `berries_aplicados` | tinyint(1) | 0 |  |
| `pagada_por` | int unsigned | - | (nullable) |
| `pagada_at` | int unsigned | - | (nullable) |

Indexes: `unique fid, semana_inicio`; `unique tid`; `estado_pago, publicada_at`

#### `mybb_op_aventuras_participantes`
Participants of an adventure request.
Migration: `docs/aventuras_ux_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `peticion_id` | int unsigned | - |  |
| `uid` | int unsigned | - | (nullable) |
| `nombre_snapshot` | varchar(255) | '' |  |
| `orden` | smallint unsigned | 0 |  |
| `created_at` | int unsigned | - |  |

Indexes: `unique peticion_id, uid`; `unique peticion_id, orden`; `uid, peticion_id`

#### `mybb_op_aventuras_propuestas_narrador`
Narrator proposals made on an adventure request.
Migration: `docs/aventuras_ux_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `peticion_id` | int unsigned | - |  |
| `narrador_uid` | int unsigned | - |  |
| `iniciada_por_uid` | int unsigned | - |  |
| `tipo` | enum('invitacion','candidatura') | - |  |
| `estado` | enum('pendiente','aceptada','rechazada','retirada','cancelada','vencida') | 'pendiente' |  |
| `mensaje` | varchar(500) | '' |  |
| `created_at` | int unsigned | - |  |
| `expires_at` | int unsigned | - |  |
| `resolved_at` | int unsigned | - | (nullable) |
| `resolved_by_uid` | int unsigned | - | (nullable) |
| `pendiente_narrador_uid` | int unsigned | - | (nullable) |

Indexes: `unique peticion_id, pendiente_narrador_uid`; `peticion_id, estado`; `narrador_uid, estado`; `estado, expires_at`

#### `mybb_op_aventuras_notificaciones`
Old Tablón notifications per user, with a unique event key. Since the global system (`mybb_op_notificaciones`) the Tablón sends and reads there; this table is kept as a fallback when the global tables do not exist and as the source of `op/staff/migrar_notificaciones.php`, which copies it without modifying it.
Migration: `docs/aventuras_ux_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `clave_evento` | varchar(96) | - |  |
| `peticion_id` | int unsigned | 0 |  |
| `uid` | int unsigned | - |  |
| `actor_uid` | int unsigned | 0 |  |
| `tipo` | varchar(40) | - |  |
| `datos_json` | text | - | (nullable) |
| `created_at` | int unsigned | - |  |
| `read_at` | int unsigned | - | (nullable) |
| `sent_at` | int unsigned | - | (nullable) |
| `attempts` | tinyint unsigned | 0 |  |

Indexes: `unique clave_evento, uid`; `uid, read_at, created_at`; `sent_at, attempts`

#### `mybb_op_notificaciones`
Global notifications, one row per notice and recipient. Only `opg_notificar()` inserts here (plus the one-time Tablón migration). Never delete by hand without reconciling the counter.
Migration: `docs/notificaciones_migration.sql` (also created by the plugin `opg_notificaciones`)  |  Engine: InnoDB, utf8mb4_unicode_ci
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `uid` | int unsigned | - | Recipient. Equals the character id |
| `tipo` | varchar(48) | - | Catalog key (`opg_notif_catalogo()`) |
| `categoria` | varchar(24) | - | Copy of the catalog: aventuras, ficha, recompensas, tecnicas, peticiones, temas |
| `origen` | varchar(8) | - | gestion, usuario or sistema (copy of the catalog) |
| `importancia` | varchar(10) | 'normal' | normal or importante (copy of the catalog) |
| `agrupable` | tinyint unsigned | 0 | 1 if events are summed into one row (`cantidad`) |
| `actor_uid` | int unsigned | 0 | Who caused it; 0 = system |
| `clave_evento` | varchar(128) | - | Event key. Unique per `uid`, case-insensitive. Groupable rows get `:leida:ID` appended when marked as seen |
| `url` | varchar(255) | - | (nullable) Internal route; the catalog builds it when empty |
| `cantidad` | int unsigned | 1 | Events summed into a groupable row |
| `datos_json` | text | - | (nullable) Only data needed to write the text (peticion_id, tema, isla, tier, actor, narrador, motivo, dias, tid, nombre). Never HTML |
| `created_at` | int unsigned | - | Creation, or last activity for a groupable row (it orders the list) |
| `leida_en` | int unsigned | - | (nullable) NULL = unread. Never goes back to NULL |
| `sent_at` | int unsigned | - | (nullable) Reserved for external channels |
| `attempts` | tinyint unsigned | 0 | Reserved |

Indexes: `unique uid, clave_evento` (`uq_evento_destinatario`); `uid, created_at, id`; `uid, categoria, created_at, id`; `uid, origen, created_at, id`; `uid, leida_en, created_at, id`; `created_at`

Retention: rows are permanent. The daily task only reconciles counters; its age and per-user limits are 0 (no limit) since 2026-12-10.

#### `mybb_op_notificaciones_contador`
Materialized unread counter, one row per user (what the header reads, by primary key).
Migration: `docs/notificaciones_migration.sql`  |  Engine: InnoDB, utf8mb4_unicode_ci
PK: `uid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `uid` | int unsigned | - |  |
| `sin_leer` | int unsigned | 0 | Unread notices |
| `importantes` | int unsigned | 0 | Of the unread, how many are `importante` |
| `actualizado` | int unsigned | - | Creation or last reconciliation (recount), not each increment. Older than 24 h triggers a recount; setting it to 0 forces one |

Sends and marks change it with relative updates; `opg_notif_reconciliar()` recounts from the rows under a row lock.

#### `mybb_op_temas_seguidos`
Threads a user follows in the Bitácora, with turn state.
Migration: `docs/bitacora_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `personaje_uid` | int unsigned | - |  |
| `tid` | int unsigned | - |  |
| `ronda_inicio_pid` | int unsigned | '0' |  |
| `override_estado` | varchar(12) | 'auto' |  |
| `narrador_uid` | int unsigned | '0' |  |
| `estado_grupo` | varchar(12) | '' |  |
| `estado_desde` | int unsigned | '0' |  |
| `creado_en` | int unsigned | - |  |
| `actualizado_en` | int unsigned | - |  |

Indexes: `unique personaje_uid, tid`; `tid`; `personaje_uid, actualizado_en`

#### `mybb_op_temas_participantes`
Characters taking part in a followed thread.
Migration: `docs/bitacora_migration.sql`  |  Engine: InnoDB
PK: `seguimiento_id, participante_uid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `seguimiento_id` | int unsigned | - |  |
| `participante_uid` | int unsigned | - |  |
| `origen` | varchar(10) | 'auto' |  |
| `creado_en` | int unsigned | - |  |

Indexes: `participante_uid`

#### `mybb_op_bitacora_eventos`
Activity history of followed threads (posts, rounds, narrator changes).
Migration: `docs/bitacora_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `seguimiento_id` | int unsigned | - |  |
| `tipo` | varchar(40) | - |  |
| `actor_uid` | int unsigned | '0' |  |
| `relacionado_uid` | int unsigned | '0' |  |
| `pid` | int unsigned | NULL | (nullable) |
| `datos` | text | - | (nullable) |
| `creado_en` | int unsigned | - |  |

Indexes: `unique seguimiento_id, tipo, pid`; `seguimiento_id, creado_en`

#### `mybb_op_bitacora_lecturas`
Per-user read cursors for the Bitácora.
Migration: `docs/bitacora_migration.sql`  |  Engine: InnoDB
PK: `personaje_uid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `personaje_uid` | int unsigned | - |  |
| `ultimo_evento_id` | int unsigned | '0' |  |
| `actualizado_en` | int unsigned | - |  |

#### `mybb_op_bitacora_header_cache`
Cached header counter per user.
Migration: `docs/bitacora_migration.sql`  |  Engine: InnoDB
PK: `personaje_uid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `personaje_uid` | int unsigned | - |  |
| `conteo_turno` | int unsigned | '0' |  |
| `conteo_al_dia` | int unsigned | '0' |  |
| `ultima_novedad_en` | int unsigned | '0' |  |
| `generado_en` | int unsigned | - |  |
| `expira_en` | int unsigned | - |  |

Indexes: `expira_en`

#### `mybb_op_thread_roles`
Roles assigned to participants in a thread (chronology support).
Migration: `docs/cronologia_thread_roles_migration.sql`  |  Engine: InnoDB
PK: `uid, tid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `uid` | int unsigned | - |  |
| `tid` | int unsigned | - |  |
| `rol` | enum('personaje','narrador') | 'personaje' |  |
| `dateline` | int unsigned | - |  |

Indexes: `tid, rol`

#### `mybb_op_halloween2026_config`
Single-row event configuration: UTC windows, status and JSON settings.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | tinyint unsigned | 1 |  |
| `timezone` | varchar(64) | - |  |
| `earn_start_utc` | datetime | - |  |
| `earn_end_utc` | datetime | - |  |
| `claims_end_utc` | datetime | - | (nullable) |
| `store_start_utc` | datetime | - | (nullable) |
| `store_end_utc` | datetime | - | (nullable) |
| `status` | varchar(24) | 'draft' |  |
| `config_json` | json | - | (nullable) |
| `updated_at` | datetime | - |  |

#### `mybb_op_halloween2026_saldos`
Calabaza balance per user.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `uid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `uid` | int unsigned | - |  |
| `ganado_total` | int | 0 |  |
| `gastado_total` | int | 0 |  |
| `saldo` | int | 0 |  |
| `fecha_ultimo_total` | datetime | - | (nullable) |
| `created_at` | datetime | - |  |
| `updated_at` | datetime | - |  |

Indexes: `ganado_total, fecha_ultimo_total, uid`

#### `mybb_op_halloween2026_movimientos`
Ledger of every Calabaza movement, with source type and note.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | bigint unsigned | auto |  |
| `uid` | int unsigned | - |  |
| `amount` | int | - |  |
| `bucket` | varchar(16) | - |  |
| `source_type` | varchar(32) | - |  |
| `source_id` | varchar(128) | - |  |
| `source_pid` | int unsigned | - | (nullable) |
| `source_tid` | int unsigned | - | (nullable) |
| `idempotency_key` | varchar(191) | - |  |
| `reverses_movement_id` | bigint unsigned | - | (nullable) |
| `actor_uid` | int unsigned | - | (nullable) |
| `note` | varchar(255) | - | (nullable) |
| `metadata_json` | json | - | (nullable) |
| `created_at` | datetime | - |  |

Indexes: `unique idempotency_key`; `unique reverses_movement_id`; `uid, created_at`; `source_type, source_id`; `source_pid`; `source_tid`

#### `mybb_op_halloween2026_publicaciones`
Posts that earned Calabazas.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `pid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `pid` | int unsigned | - |  |
| `tid` | int unsigned | - |  |
| `uid` | int unsigned | - |  |
| `original_fid` | int unsigned | - |  |
| `original_dateline` | int unsigned | - |  |
| `original_role_eligible` | tinyint(1) | 0 |  |
| `is_first_post` | tinyint(1) | 0 |  |
| `original_prefix_id` | int unsigned | 0 |  |
| `post_visible` | tinyint | 0 |  |
| `thread_visible` | tinyint | 0 |  |
| `reconcile_status` | varchar(24) | 'observed' |  |
| `last_reason` | varchar(64) | - | (nullable) |
| `created_at` | datetime | - |  |
| `updated_at` | datetime | - |  |

Indexes: `tid, pid`; `uid, original_dateline`; `original_role_eligible, original_dateline`

#### `mybb_op_halloween2026_bonos_diarios`
Daily bonus claims.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `uid, event_day`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `uid` | int unsigned | - |  |
| `event_day` | date | - |  |
| `pid` | int unsigned | - | (nullable) |
| `movement_id` | bigint unsigned | - | (nullable) |
| `status` | varchar(16) | 'assigned' |  |
| `created_at` | datetime | - |  |
| `updated_at` | datetime | - |  |

Indexes: `unique pid`; `movement_id`

#### `mybb_op_halloween2026_tienda_items`
Event store catalog.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `slug` | varchar(64) | - |  |
| `nombre` | varchar(120) | - |  |
| `descripcion` | varchar(500) | '' |  |
| `imagen` | varchar(500) | - | (nullable) |
| `categoria` | varchar(64) | 'Recompensas' |  |
| `coste` | int unsigned | - |  |
| `reward_type` | varchar(32) | - |  |
| `reward_json` | json | - |  |
| `stock_global` | int unsigned | - | (nullable) |
| `stock_vendido` | int unsigned | 0 |  |
| `limite_personaje` | int unsigned | - | (nullable) |
| `starts_at_utc` | datetime | - | (nullable) |
| `ends_at_utc` | datetime | - | (nullable) |
| `orden` | int | 0 |  |
| `activo` | tinyint(1) | 1 |  |
| `created_at` | datetime | - |  |
| `updated_at` | datetime | - |  |

Indexes: `unique slug`; `activo, orden, id`

#### `mybb_op_halloween2026_compras`
Event store purchases.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | bigint unsigned | auto |  |
| `uid` | int unsigned | - |  |
| `total` | int unsigned | - |  |
| `estado` | varchar(24) | 'pending' |  |
| `idempotency_key` | varchar(191) | - |  |
| `error_internal` | text | - | (nullable) |
| `created_at` | datetime | - |  |
| `updated_at` | datetime | - |  |
| `completed_at` | datetime | - | (nullable) |

Indexes: `unique idempotency_key`; `uid, created_at`; `estado, created_at`

#### `mybb_op_halloween2026_compra_lineas`
Lines of each purchase.
Migration: `docs/halloween2026_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | bigint unsigned | auto |  |
| `purchase_id` | bigint unsigned | - |  |
| `item_id` | int unsigned | - |  |
| `cantidad` | int unsigned | - |  |
| `precio_unitario` | int unsigned | - |  |
| `nombre_snapshot` | varchar(120) | - |  |
| `reward_json` | json | - |  |
| `created_at` | datetime | - |  |

Indexes: `purchase_id, id`; `item_id, created_at`

#### `mybb_op_halloween2026_secretos_alertas`
Alerts raised when a decoy secret is triggered.
Migration: `docs/halloween2026_secretos_alertas_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `uid` | int unsigned | - |  |
| `tipo` | varchar(16) | - |  |
| `detalle` | varchar(255) | '' |  |
| `ip` | varchar(45) | '' |  |
| `user_agent` | varchar(255) | '' |  |
| `created_at` | datetime | - |  |

Indexes: `uid, tipo`; `created_at`

#### `mybb_op_halloween2026_secretos`
Hidden-secret claims; the first discoverer of each secret is enforced by a unique index.
Migration: `docs/halloween2026_secretos_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `secreto` | varchar(32) | - |  |
| `uid` | int unsigned | - |  |
| `es_primero` | tinyint(1) | 0 |  |
| `primero_marca` | tinyint | NULL | (nullable) |
| `premio` | varchar(16) | '' |  |
| `movement_id` | bigint unsigned | - | (nullable) |
| `created_at` | datetime | - |  |

Indexes: `unique secreto, uid`; `unique secreto, primero_marca`; `uid, created_at`

#### `mybb_op_panel_tactico_posts`
Posts tracked by the tactical panel.
Migration: `docs/panel_tactico_migration.sql`  |  Engine: InnoDB
PK: `pid`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `pid` | int unsigned | - |  |
| `tid` | int unsigned | - |  |
| `uid` | int unsigned | '0' |  |
| `source_hash` | char(64) | - |  |
| `event_count` | smallint unsigned | '0' |  |
| `index_status` | varchar(16) | 'actualizado' |  |
| `error_message` | varchar(500) | '' |  |
| `indexed_at` | int unsigned | - |  |

Indexes: `tid,index_status`; `indexed_at`

#### `mybb_op_panel_tactico_eventos`
Events recorded by the tactical panel.
Migration: `docs/panel_tactico_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | bigint unsigned | auto |  |
| `tid` | int unsigned | - |  |
| `pid` | int unsigned | - |  |
| `uid` | int unsigned | '0' |  |
| `author_name` | varchar(120) | '' |  |
| `post_order` | smallint unsigned | - |  |
| `event_type` | varchar(32) | - |  |
| `entity_id` | varchar(255) | '' |  |
| `data_json` | mediumtext | - | (nullable) |
| `event_status` | varchar(16) | 'valido' |  |
| `visibility_scope` | varchar(24) | 'publico' |  |
| `visibility_ref` | int unsigned | '0' |  |
| `source_start` | int unsigned | '0' |  |
| `source_end` | int unsigned | '0' |  |
| `source_hash` | char(64) | - |  |
| `post_dateline` | int unsigned | - |  |
| `is_current` | tinyint(1) unsigned | '1' |  |
| `indexed_at` | int unsigned | - |  |

Indexes: `unique pid,source_hash,post_order`; `pid,is_current,post_order`; `tid,event_type,is_current`; `uid,tid,is_current`

#### `mybb_op_periodicos`
Newspaper editions.
Migration: `docs/periodico_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `publicacion` | enum('periodico','prensa_rosa') | 'periodico' |  |
| `slug` | varchar(100) | - |  |
| `numero` | int unsigned | - |  |
| `titulo` | varchar(255) | - |  |
| `subtitulo` | varchar(500) | '' |  |
| `portada` | varchar(500) | '' |  |
| `tema` | varchar(32) | 'clasico' |  |
| `estado` | enum('borrador','publicado','archivado') | 'borrador' |  |
| `fecha_publicacion` | datetime | - | (nullable) |
| `autor_uid` | int unsigned | - |  |
| `firma_visible` | varchar(120) | 'Big News Morgans' |  |
| `fecha_creacion` | datetime | - |  |
| `fecha_actualizacion` | datetime | - |  |

Indexes: `unique publicacion, slug`; `unique publicacion, numero`; `publicacion, estado, fecha_publicacion`

#### `mybb_op_periodico_paginas`
Pages of a newspaper edition.
Migration: `docs/periodico_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `periodico_id` | int unsigned | - |  |
| `orden` | smallint unsigned | - |  |
| `titulo` | varchar(255) | '' |  |
| `tema` | varchar(32) | '' |  |

Indexes: `unique periodico_id, orden`; `periodico_id`

#### `mybb_op_periodico_bloques`
Content blocks of a newspaper page.
Migration: `docs/periodico_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `pagina_id` | int unsigned | - |  |
| `orden` | smallint unsigned | - |  |
| `tipo` | varchar(32) | - |  |
| `contenido_json` | mediumtext | - |  |

Indexes: `unique pagina_id, orden`; `pagina_id`

#### `mybb_op_periodico_auditoria`
Audit trail of newspaper edits.
Migration: `docs/periodico_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | bigint unsigned | auto |  |
| `periodico_id` | int unsigned | - |  |
| `pagina_id` | int unsigned | - | (nullable) |
| `bloque_id` | int unsigned | - | (nullable) |
| `uid` | int unsigned | - |  |
| `accion` | varchar(32) | - |  |
| `detalle_json` | mediumtext | - |  |
| `fecha` | datetime | - |  |

Indexes: `periodico_id, fecha`

#### `mybb_op_punkrecords_cache`
Cache of assistant answers.
Migration: `docs/punkrecords_migration.sql`  |  Engine: InnoDB
PK: `hash`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `hash` | char(40) | - |  |
| `fuentes` | varchar(255) | '' |  |
| `creado_en` | int unsigned | - |  |

Indexes: `creado_en`

#### `mybb_op_punkrecords_cuota`
Assistant usage quota per user.
Migration: `docs/punkrecords_migration.sql`  |  Engine: InnoDB
PK: `dia`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `dia` | date | - |  |
| `llamadas_gen` | int unsigned | 0 |  |
| `llamadas_emb` | int unsigned | 0 |  |
| `llamadas_staff` | int unsigned | 0 |  |

#### `mybb_op_punkrecords_log`
Log of assistant queries.
Migration: `docs/punkrecords_mvp_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int unsigned | auto |  |
| `uid` | int unsigned | - |  |
| `pregunta` | varchar(500) | - |  |
| `resultado` | varchar(12) | - |  |
| `error` | ms | 0 |  |
| `creado_en` | int unsigned | - |  |

Indexes: `uid, creado_en`; `creado_en`

#### `mybb_op_tripulaciones`
Crews.
Migration: `docs/tripulaciones_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int(11) | auto |  |
| `nombre` | varchar(80) | - |  |
| `faccion` | varchar(20) | - |  |
| `logo` | varchar(255) | '' |  |
| `lider_fid` | int(11) | - |  |
| `mensaje_publico` | varchar(255) | '' |  |
| `buscando_miembros` | tinyint(1) | '0' |  |
| `estado` | tinyint(4) | '0' | 0=Activa, 1=Inactiva, 2=Disuelta |
| `ideales` | text | - | (nullable) |
| `jerarquia_texto` | text | - | (nullable) |
| `otros` | text | - | (nullable) |
| `link_formacion` | varchar(255) | '' |  |
| `berries` | int(11) | '0' |  |
| `nika` | int(11) | '0' |  |
| `kuro` | int(11) | '0' |  |
| `created_at` | int(11) | - |  |

Indexes: `unique nombre`; `faccion`; `estado`; `uid, estado`; `estado`

#### `mybb_op_tripulaciones_solicitudes`
Crew requests and changes, with staff details.
Migration: `docs/tripulaciones_migration.sql`  |  Engine: InnoDB
PK: `id`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `id` | int(11) | auto |  |
| `uid` | int(11) | - |  |
| `nombre_propuesto` | varchar(80) | - |  |
| `faccion` | varchar(20) | - |  |
| `bandera` | varchar(255) | '' |  |
| `link` | varchar(255) | '' |  |
| `usuarios_iniciales_json` | mediumtext | - |  |
| `lider_fid` | int(11) | - |  |
| `jerarquia_texto` | text | - | (nullable) |
| `ideales` | text | - | (nullable) |
| `detalles` | text | - | (nullable) |
| `detalles_staff` | text | - | (nullable) |
| `estado` | tinyint(4) | '0' | 0=pendiente, 1=aprobada, 2=rechazada |
| `comentario_staff` | text | - | (nullable) |
| `created_at` | int(11) | - |  |
| `updated_at` | int(11) | - |  |
| `resuelto_at` | int(11) | NULL | (nullable) |
| `resuelto_por` | int(11) | NULL | (nullable) |

Indexes: `uid, estado`; `estado`

### Columns Added or Changed by Migrations in Existing Tables

| Table | Change | Migration |
|-------|--------|-----------|
| `mybb_op_peticionAventuras` | Added `isla_fid`, `dia`, `motivo_denegacion`, `idea_narrador`, `motivo_renuncia`, `editado_at`; adjusted `tier_seleccionado`, `dificultad_texto`, `dificultad_color`, `descripcion_tier`, `enemigos_json`, `inframundo` | `aventuras_migration.sql` |
| `mybb_op_peticionAventuras` | Added `tipo` (`normal` or `autonarrada`) | `aventuras_autonarradas_migration.sql` |
| `mybb_op_peticionAventuras` | Added in-game date `ano` and `estacion` | `aventuras_autonarrada_fecha_migration.sql` |
| `mybb_op_aventuras_autonarradas` | Added `entregada_at` | `aventuras_autonarradas_entrega_migration.sql` |
| `mybb_op_narradores_disponibles` | `mensaje` widened to 500; added `frecuencia`, `tiers`, `estilo` | `aventuras_oferta_mensaje_migration.sql`, `aventuras_tablon_diseno_migration.sql` |
| `mybb_op_temas_seguidos` | Added `narrador_uid`, `estado_grupo`, `estado_desde` | `bitacora_migration.sql` |
| `mybb_op_cofres` | Added `custom_data` (JSON, nullable) | `cofres_custom_data_migration.sql` |
| `mybb_op_entrenamientos_usuarios` | `recompensa` is now `decimal(10,2)` (training XP with two decimals) | `entrenamiento_recompensa_decimal_migration.sql` |
| `mybb_op_punkrecords_log` | Added `fuentes` and `username` | `punkrecords_migration.sql` |
| `mybb_op_tripulaciones_solicitudes` | Added `detalles_staff` | `tripulaciones_migration.sql` |

## Entity Relationships

```
mybb_users.uid ─────────────── mybb_op_fichas.fid (1:1)
                │
                ├── mybb_op_inventario.uid (1:N)
                ├── mybb_op_tec_aprendidas.uid (1:N)
                ├── mybb_op_tec_para_aprender.uid (1:N)
                ├── mybb_op_tecnicas_usuarios.uid (1:N, training queue)
                ├── mybb_op_virtudes_usuarios.uid (1:N)
                ├── mybb_op_entrenamientos_usuarios.uid (1:1, active training)
                ├── mybb_op_crafteo_usuarios.uid (1:N)
                ├── mybb_op_creacion_usuarios.uid (1:N)
                ├── mybb_op_oficios_usuarios.uid (1:N)
                ├── mybb_op_fichas_secret.fid (1:N)
                ├── mybb_op_hentai.uid (1:1)
                ├── mybb_op_experiencia_limite.uid (1:N per week)
                ├── mybb_op_codigos_usuarios.uid (1:N)
                ├── mybb_op_recompensas_usuarios.uid (1:N)
                ├── mybb_op_intercambios.uid / r_uid (N:N)
                ├── mybb_op_tirada_*.uid (1:N, all gacha tables)
                └── mybb_op_audit_general.uid (1:N)

mybb_op_objetos.objeto_id ──── mybb_op_inventario.objeto_id (1:N)
                │
                ├── mybb_op_crafteo_usuarios.objeto_id (1:N)
                ├── mybb_op_consumir.objeto_id (1:N)
                ├── mybb_op_cofres.objeto_id (1:N)
                └── mybb_Objetos_Inframundo.objeto_id (1:N)

mybb_op_tecnicas.tid ──────── mybb_op_tec_aprendidas.tid (1:N)
                │
                ├── mybb_op_tec_para_aprender.tid (1:N)
                ├── mybb_op_tecnicas_usuarios.tid (1:N)
                └── mybb_op_tecnicas_mantenidas.tecnica_id (1:N)

mybb_op_virtudes.virtud_id ── mybb_op_virtudes_usuarios.virtud_id (1:N)

mybb_op_akumas.akuma_id ───── mybb_op_fichas.akuma (1:1)

mybb_op_npcs.npc_id ───────── mybb_op_npcs_usuarios.npc_id (1:N)
                └──────────── mybb_op_mascotas.npc_id (1:N)

mybb_threads.tid ──────────── mybb_op_thread_personaje.tid (1:N)
                │
                ├── mybb_op_dados.tid (1:N)
                ├── mybb_op_consumir.tid (1:N)
                ├── mybb_op_hide.tid (1:N)
                ├── mybb_op_tecnicas_mantenidas.tid (1:N)
                ├── mybb_op_tiradanaval.tid (1:N)
                └── mybb_op_viajes (referenced via forum threads)

mybb_op_islas.isla_id ─────── mybb_op_isla_eventos.isla_id (1:N)

mybb_op_cofres.cofre_id ───── (grouped by cofre_id, multiple loot rows per chest type)

Tables from migrations:
mybb_op_peticionAventuras.id ─ mybb_op_aventuras_participantes.peticion_id (1:N)
                │
                ├── mybb_op_aventuras_propuestas_narrador.peticion_id (1:N)
                ├── mybb_op_aventuras_entregas.peticion_id (1:N)
                ├── mybb_op_aventuras_autonarradas.peticion_id (1:1, self-narrated)
                └── mybb_op_aventuras_notificaciones.peticion_id (1:N)

mybb_users.uid ──┬── mybb_op_notificaciones.uid (1:N, recipient; unique with clave_evento)
                 └── mybb_op_notificaciones_contador.uid (1:1, unread counter)

mybb_users.uid ──┬── mybb_op_halloween2026_saldos.uid (1:1, Calabaza balance)
                 ├── mybb_op_halloween2026_movimientos.uid (1:N, ledger)
                 ├── mybb_op_halloween2026_compras.uid (1:N) ── mybb_op_halloween2026_compra_lineas.purchase_id (1:N)
                 └── mybb_op_halloween2026_secretos.(uid, secreto) (first discoverer is unique per secret)

mybb_threads.tid ──┬── mybb_op_temas_seguidos.tid (1:N, followers)
                   ├── mybb_op_temas_participantes.tid (1:N)
                   ├── mybb_op_bitacora_eventos.tid (1:N)
                   └── mybb_op_thread_roles.tid (1:N)

mybb_op_periodicos.id ── mybb_op_periodico_paginas.periodico_id (1:N) ── mybb_op_periodico_bloques.pagina_id (1:N)
```

## Notes

- **No foreign keys are enforced**: All relationships are logical, maintained by application code. There are no `FOREIGN KEY` constraints in the schema.
- **Mixed engines**: Some tables use InnoDB, others MyISAM. The InnoDB tables support transactions; MyISAM tables do not.
- **ID patterns**: `objeto_id` uses string IDs. Custom user items append `-{uid}-{count}` to the base ID. Technique IDs use prefixed codes (`DCO001`, `T001`, etc.). Virtue IDs use `V***`/`D***` format.
- **JSON columns**: `fichas.belicas`, `fichas.oficios`, `fichas.estilos`, `fichas.elementos`, `fichas.equipamiento`, and `npcs.info` store structured data as native JSON columns.
- **Timestamps**: Some tables use `int` Unix timestamps, others use `timestamp` MySQL type. No consistency enforced.
- **`mybb_op_fichas` has a trigger** that creates a row in `mybb_audit_op_fichas` on every UPDATE. This means frequent writes to the audit table on any character change.
- **Haki columns on `mybb_op_fichas`**: `hao` is -1 when the character has no Haoshoku, 0 when it has it but not awakened, and 1 to 8 for the awakened level. `kenbun` and `buso` are 0 (not awakened) or 1 to 8. `hao_chance` is the number of Haki del Rey rolls available ("Lanzadas Haki del Rey"); the roll page decrements it.
- **`mybb_op_fichas.elementos`** is JSON with `Piro`, `Aqua`, `Aero`, `Electro` and `Cryo` set to 1 (unlocked) or 0. The matching Elemental techniques are `PIR001`/`PIR301`, `AQU001`/`AQU301`, `AER001`/`AER301`, `ELE001`/`ELE301` and `CRY001`/`CRY301` (Dominio and Recubrimiento).
- **`mybb_op_fichas.aprobada_por`** holds the approver's name; the values `sin_aprobar` and `pendiente_reset` block upgrades and item redemptions.
- **Redeemable items** are ordinary `mybb_op_inventario` rows: `THR001` (Tirada de Haki del Rey), `PEESP001` (Pergamino de Estilo Elemental) and `TARM001` to `TARM005` (weapon tickets, the digit is the tier). The weapon granted keeps the same base id with the tier digit changed (for example `AMUM001` to `AMUM003`). `mybb_op_inventario` has a unique key on `(objeto_id, uid)`.
- **Production can be ahead of this document.** New tables normally arrive through a `docs/*_migration.sql` file; add them to the "Tables Added by Migrations" section when that happens.
