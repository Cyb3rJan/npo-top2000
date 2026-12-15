# Top 2000 Control Center voor WordPress

Een WordPress-plugin die het NPO Radio 2 Top 2000-dashboard van de Home Assistant-versie (1.9.7) naar WordPress brengt: hetzelfde Control Center met dezelfde kaarten, dezelfde weergaveopties, stemlijsten, favorietenlijsten, ranglijstzoeker, dagplanning, live tijdlijn en testmodus.

> **Met dank aan Quevinsta.** De Home Assistant-versie waarop deze plugin is gebaseerd is gemaakt door Quevinsta: [Quevinsta/home-assistant-top2000](https://github.com/Quevinsta/home-assistant-top2000). Zonder dat project was deze WordPress-port er niet geweest.

De plugin is geschreven in gewone PHP, JavaScript en CSS: geen buildstap, geen Node, geen externe front-end libraries en geen tracking. De lijsten staan in de eigen WordPress-database, de kaarten praten met de eigen REST-API van de plugin.

![Top 2000 Control Center](docs/images/dashboard.png)

## Inhoud

- [Functies](#functies)
  - [De kaarten](#de-kaarten)
  - [Weergave en persoonlijke voorkeuren](#weergave-en-persoonlijke-voorkeuren)
  - [Testmodus](#testmodus)
- [Installatie](#installatie)
- [De lijst importeren en bijhouden](#de-lijst-importeren-en-bijhouden)
- [Gebruik op de site](#gebruik-op-de-site)
- [Instellingen en beheer](#instellingen-en-beheer)
- [REST-API](#rest-api)
- [Zo werkt het](#zo-werkt-het)
  - [Uitzendvenster en fases](#uitzendvenster-en-fases)
  - [Gedraaid en voortgang](#gedraaid-en-voortgang)
  - [Matchen van nummers](#matchen-van-nummers)
  - [Dagplanning en tijdlijn](#dagplanning-en-tijdlijn)
- [Database, opties en cron](#database-opties-en-cron)
- [Bestandsindeling](#bestandsindeling)
- [Ontwikkelen en testen](#ontwikkelen-en-testen)
- [Privacy](#privacy)
- [Licentie](#licentie)

## Functies

### De kaarten

De plugin levert dertien kaarten. Elke kaart kan op de beheerpagina en per apparaat in de layoutmodal verborgen of verplaatst worden.

| Kaart | Wat hij doet |
| --- | --- |
| **Nu op de radio** | Huidig nummer met artiest, titel, notering, uitzendprogramma, albumhoes, live stream met afspeel- en stopknop en volumeregeling. Toont voor de uitzending het eerstvolgende nummer of de aftelling. |
| **Radioprogramma** | Lopend programma van NPO Radio 2 met presentator, zendtijd, voortgangsbalk en het volgende programma. |
| **Countdown** | Afteller naar 25 december 00:00 (start) of, tijdens de uitzending, naar het einde. Met feestdagthema in de kerstperiode. |
| **Volgende nummers** | De komende nummers op de lijst (aantal instelbaar, standaard 5) met verwachte tijden. |
| **Recent afgespeeld** | De laatst gedraaide nummers met tijdstip en notering. |
| **Ranglijstvoortgang** | Hoeveel van de 2000 nummers gedraaid zijn: aantal, resterend, percentage en een voortgangsbalk. |
| **Live tijdlijn** | Chronologische tijdlijn van waargenomen noteringen tijdens de uitzending, met de tijd waarop ze gehoord zijn. |
| **Dagplanning** | Verwacht tijdschema per dag: welke notering wanneer langs komt. Bladeren per dag en per blok van 50 nummers. |
| **Mijn stemlijst** | Meerdere stemlijsten per gebruiker (maximaal 10). Nummers toevoegen via een NPO Radio 2-lijstlink of handmatig, afvinken tijdens de uitzending, lijstnaam wijzigen, verwijderen. |
| **Favorieten** | Favorietenlijsten met dezelfde bediening: aanmaken, hernoemen, nummers toevoegen en verwijderen. |
| **Ranglijst zoeken** | Zoeken in de Top 2000 van het gekozen jaar op titel of artiest, met noteringdetail (positie, vorig jaar, verschil) en "artiest in cijfers". |
| **Top 2000 Insights** | Jaaroverzichten: noteringen, stijgers en dalers, nieuwe binnenkomers en kengetallen per jaargang. |
| **Servermonitoring** | Status van de Radiostream, de Programma-API, de ranglijst en het aantal nummers, plus het laatste contactmoment van de cron. |

### Weergave en persoonlijke voorkeuren

- **Tickerbalk**: aan of uit in de instellingen (standaard aan). Scrolt tijdens de uitzending het huidige nummer en de volgende vijf noteringen, en schuift automatisch door wanneer het volgende nummer begint.
- **Spoiler-vrij**: verbergt noteringen en posities tot ze gedraaid zijn. De stand staat per gebruiker in `localStorage`.
- **Compact**: dichtere kaarten voor kleinere schermen.
- **Volledig scherm**: het dashboard vult het browservenster en heeft een eigen indeling met vier voorinstellingen (Standaard, Lange speellijst, Albumhoes centraal, Compact overzicht), instelbare hoes- en tekstgrootte, optionele bovenbalk en automatisch passende volgende nummers.
- **Indeling per apparaat bewerken**: kaarten verbergen en de volgorde wijzigen door te slepen of met pijltjes, apart voor desktop, mobiel en volledig scherm. Opgeslagen in `localStorage`.
- **Exporteren en importeren**: de gekozen indeling als JSON tekst uitwisselen tussen apparaten.
- **Onthouden van je positie**: de gekozen weergave blijft bewaard na herladen.
- Donker Control Center-thema met een eigen accentkleur en respect voor `prefers-reduced-motion`.

### Testmodus

Beheerders kunnen in de layoutmodal **Testmodus** aanzetten. Zolang de uitzending niet live is, levert de plugin dan vaste testwaarden (onder andere notering 1567, Billy Joel) waardoor alle kaarten, de tijdlijn en de voortgang te bekijken zijn zonder op 25 december te wachten. De testmodus staat in de WordPress-optie `npo_top2000_testmodus` en werkt alleen buiten de livefase.

## Installatie

Vereisten: WordPress 6.0 of hoger, PHP 8.0 of hoger, en schrijfrechten op de database. Er zijn geen Composer- of Node-afhankelijkheden.

**Via de beheerpagina**

1. Download de laatste release (zip) of bouw de zip zelf uit de pluginmap.
2. Ga naar **Plugins → Nieuwe toevoegen → Plugin uploaden**.
3. Kies `npo-top2000-2.4.0.zip`, klik **Nu installeren** en daarna **Activeren**.

**Handmatig**

Kopieer de map `npo-top2000` naar `wp-content/plugins/` en activeer de plugin onder **Plugins**.

Bij activeren maakt de plugin de databasetabel aan, zet hij standaardinstellingen en plant hij de cron-taken in. De plugin bevat **geen lijsten**: die importeer je daarna (zie hieronder).

## De lijst importeren en bijhouden

De lijsten staan in de tabel `{prefix}npo_top2000_entries` met de kolommen `edition`, `position`, `artist`, `title` en `release_year`. Eén rij is één notering; 2000 noteringen per editie. De plugin ondersteunt de jaargangen vanaf 1999 tot en met het huidige jaar.

**Beheer:** ga naar **Instellingen → Top 2000**. Daar staan:

- het overzicht van geïmporteerde jaargangen met aantallen en de laatst geïmporteerde datum;
- een knop om de actuele jaargang automatisch op te halen bij NPO Radio 2;
- een uploadformulier voor een `.xlsx`, `.xls` of `.csv`-bestand (kolommen Notering, Titel, Artiest, Jaartal);
- opties voor de cachetijd, albumhoezen, accentkleur, afteldatum en het aantal recente nummers;
- een knop om de cache te legen en om de geregistreerde "gedraaid"-status te wissen;
- een knop om het jaartal van de ranglijst te wisselen.

**Automatisch:** in december controleert de plugin elke vijf minuten (via de cron `npo_top2000_warm`) of de officiële lijst van het jaar al bekend is. Zodra NPO Radio 2 de lijst publiceert, detecteert de plugin de Excel- of xls-url via de NPO-frontend en de chart-API, importeert de lijst en stuurt een e-mail naar het beheeradres. Een bestaande editie wordt alleen overschreven als de import geslaagd is.

**Let op:** de officiële lijst is de bron van waarheid voor noteringen en posities. Een geüploade CSV of Excel moet dezelfde kolommen en 2000 posities bevatten; anders weigert de import of neemt hij alleen de geldige rijen over.

## Gebruik op de site

Drie manieren om het dashboard te tonen:

- **Shortcode** `[top2000]` of met een vast jaar: `[top2000 edition="2026"]`.
- **Gutenberg-blok**: "Top 2000 Control Center" in de blokkenkiezer.
- **Widget**: "Top 2000" (gebruikt de compacte weergave).

De pagina laadt de kaarten asynchroon via de REST-API van de plugin (`/wp-json/npo-top2000/v1/` of `?rest_route=` als permalinks uit staan). De frontend gebruikt `npoTop2000` (rest-url, nonce, ingelogd, stream, versie) uit `wp_localize_script`.

## Instellingen en beheer

**Instellingen → Top 2000** (locale beheerder) regelt:

- `ttl`: cachetijd in seconden (standaard 45) voor externe API's;
- `artwork`: albumhoezen aan of uit;
- `accent`: accentkleur (standaard `#e2001a`);
- `countdown`: wel of geen afteller (standaard 12-25);
- `recent`: aantal recente nummers (standaard 4);
- `next`: aantal volgende nummers (standaard 5, via de optie `jaar`/`next` in de plugininstellingen);
- `jaar`: vast jaartal forceren (0 = nieuwste beschikbare jaargang).

De plugin gebruikt **geen** externe diensten tenzij je zelf importeert: de frontend haalt alleen de eigen REST-API en de NPO-stream (`https://icecast.omroep.nl/radio2-bb-mp3`) aan. De stream is te filteren via de constante `NPO_TOP2000_STREAM`.

## REST-API

Alles onder `npo-top2000/v1`. Lezen mag voor iedereen; schrijven aan stemlijsten en favorieten vereist een ingelogde gebruiker en de standaard WordPress-nonce (cookie-authenticatie). De testmodus is alleen voor beheerders.

| Methode | Route | Doe |
| --- | --- | --- |
| GET | `/state` | Alles wat de kaarten nodig hebben in één keer: fase, huidig nummer, programma, volgende nummers, recent, voortgang, monitoring. Query: `next`, `recent`, `test`. |
| GET | `/day-planning` | Verwachte tijden per dag. Query: `day` (leeg = vandaag/start), `offset` (50 per pagina). |
| GET | `/timeline` | Live tijdlijn. Query: `offset` of `page`. |
| GET | `/ranking` | Zoeken in de ranglijst. Query: `q`, `year`, `offset`. |
| GET | `/search` | Zelfde zoekfunctie, lichtere vorm voor de zoekkaart. Query: `q`. |
| GET | `/track/(?P<position>\d+)` | Noteringdetail van één positie, met historie. Query: `year`. |
| GET | `/insights` | Jaaroverzicht. Query: `year`. |
| GET | `/artist` | "Artiest in cijfers": noteringen, hoogste positie, aantal jaren. Query: `name`. |
| GET | `/cover` | Albumhoes opzoeken (via iTunes Search). Query: `artist`, `title`. |
| GET/POST | `/votes` | Stemlijsten lezen (GET) of aanmaken/toevoegen/afvinken (POST). `id`, `label`, `track`, `mode`. |
| GET/POST | `/favorites` | Favorietenlijsten lezen of bewerken. `list_id`, `label`, `artist`, `title`, `year`. |
| POST | `/test` | Testmodus aan of uit (beheerder). Body: `on`. |

Voorbeeld:

```bash
curl "https://example.com/wp-json/npo-top2000/v1/state?next=5&recent=4"
curl "https://example.com/wp-json/npo-top2000/v1/ranking?q=queen&year=2026"
```

Foutmeldingen gebruiken de vorm `{"code":"npo_votes","message":"...","data":null}` met HTTP 400/500. Lijst-ID's accepteren alleen letters, cijfers, `_` en `-` en zijn hoofdlettergevoelig.

## Zo werkt het

### Uitzendvenster en fases

De uitzending loopt van **25 december 00:00 tot 1 januari 00:00** (tijdzone Europe/Amsterdam). De engine kent de fases:

- `countdown`: voor 25 december, aftellen naar de start;
- `live`: tijdens de uitzending;
- `archief`: na 1 januari, terugblik.

De lijst van een editie bevat 2000 posities, van 1 (hoogste) tot 2000 (laatste). De engine rekent tijden en verwachtingen op basis van dit venster en de vastgelegde waarnemingen.

### Gedraaid en voortgang

'Gedraaid' wordt alleen bijgehouden **binnen het uitzendvenster**: de sleutels bestaan uit `jaar:positie` en worden alleen toegevoegd als een nummer daadwerkelijk in de uitzending voorbij komt. Buiten 25 december tot 1 januari wordt de optie automatisch opgeschoond, zodat tellingen niet blijven hangen. De voortgangskaart toont het aantal gedraaid, resterend en het percentage.

### Matchen van nummers

De NPO-stream en programma-API leveren ruwe titel- en artiestnamen. De engine normaliseert die (hoofdletters, diakritische tekens, leestekens, spaties), kent spelvarianten en samenwerkingen (`ft`, `feat`, `&`, `x`, `with`, lijstvormen zoals "A & B"), en matcht dan tegen de noteringen van de gekozen jaargang. Als een nummer niet exact te matchen is, blijft de positie onbekend en wordt de losse tracknaam getoond. Dezelfde notering kan maar één keer geteld worden.

### Dagplanning en tijdlijn

De dagplanning gebruikt de officiele NPO-uitzendplanning: alle 2000 noteringen in 168 uurblokken van 25 december 00:00 tot 1 januari 00:00. De blokken staan als ranggrenzen in de plugin; elk nummer krijgt het uurblok als uitzendtijd. Zonder officieel schema valt de plugin terug op een schatting op basis van de gemiddelde speelduur. De tijdlijn is een log van waargenomen nummers met `observed_at`-tijdstempel; de cron vult die aan tijdens de livefase. Voor het begin van de uitzending is de tijdlijn leeg en tonen de kaarten een uitleg in plaats van een foutmelding.

## Database, opties en cron

**Tabel**

- `{prefix}npo_top2000_entries`: `id`, `edition`, `position`, `artist`, `title`, `release_year`; index op `(edition, position)` en op `(edition, artist)`.

**Opties**

- `npo_top2000_settings`: array met `ttl`, `artwork`, `accent`, `countdown`, `recent`, `next`, `jaar`;
- `npo_top2000_dbversie`: huidige pluginversie voor schema-upgrades;
- `npo_top2000_played`: geregistreerde posities binnen het uitzendvenster;
- `npo_top2000_last_contact`: tijdstip laatste cron-update;
- `npo_top2000_testmodus`: testmodus aan/uit;
- `npo_top2000_auto_resultaat`: datum laatste automatische import;
- `npo_top2000_live`: waargenomen tijdlijnregels;
- transients voor de REST-caches (`npo_t2000_dp_*`, `npo_t2000_rank_*`, `npo_top2000_lijst_check`).

**Gebruikersmeta**

- `npo_top2000_votelists`, `npo_top2000_favoritelists`, `npo_top2000_favorites`, `npo_top2000_favexamplelists` (oud schema, wordt gemigreerd).

**Cron**

- `npo_top2000_warm`: elke vijf minuten (`npo_top2000_five_minutes`) - cache warmen, gedraaid bijwerpen, tijdlijn bijwerken, lijstcontroleren;
- `npo_top2000_minute`: elke minuut (`npo_top2000_one_minute`) - live volgen tijdens de uitzending;
- `npo_top2000_lijst_check`: onderdeel van `warm`, controleert in december of de nieuwe jaarlijst al beschikbaar is en importeert die.

De plugin plant beide taken bij activeren en in `init()` als ze ontbreken. Op hosting met WP-Cron uit worden ze overgeslagen; zet dan een echte cron op `wp-cron.php` of gebruik een systeemcron.

## Bestandsindeling

```text
npo-top2000/
├── npo-top2000.php              pluginheader, opties, cron, shortcode, block, widget
├── readme.txt                   WordPress readme (changelog, metadata)
├── README.md                    dit document
├── LICENSE                      GPL-2.0
├── assets/
│   ├── css/top2000.css          Control Center-thema (donker/licht)
│   └── js/panel.js              alle kaarten, REST-client, layout en modals
├── includes/
│   ├── class-npo-top2000-engine.php   rekenlaag: fases, matchen, planning, insights
│   ├── class-npo-top2000-rest.php     REST-routes en caches
│   ├── class-npo-top2000-client.php   NPO-stream/API-client en gedraaid-registratie
│   ├── class-npo-top2000-list.php     databasetabel, import, zoeken, voortgang
│   ├── class-npo-top2000-excel.php    xlsx/xls/csv-parser
│   ├── class-npo-top2000-widget.php   WordPress-widget
│   ├── render.php                     kaartdefinities en renderhelpers
│   └── beheer.php                     beheerpagina en automatische import
└── docs/images/dashboard.png    screenshot voor dit document
```

## Ontwikkelen en testen

De plugin heeft geen buildstap. Een wijziging in `includes/` of `assets/` is direct actief na uploaden.

- **Lokaal draaien**: kopieer de map naar `wp-content/plugins/` van een test-WordPress en activeer de plugin. Een snelle lokale omgeving is bijvoorbeeld `php -S 127.0.0.1:8899` met de map als documentroot.
- **Linten**: `php -l` op alle PHP-bestanden en `node --check assets/js/panel.js`.
- **REST testen**: met de WordPress-nonce of via `wp eval` in een testinstallatie; de REST-routes staan onder `npo-top2000/v1`.
- **Release bouwen**: maak een zip van de map zonder `*.DS_Store` en `*.zip` (bijvoorbeeld `zip -qr npo-top2000.zip npo-top2000`). De zip bevat alleen code; lijsten horen in de database.
- **Debug**: in de browserconsole zet `window.__npoErr` de laatste JavaScript-fout. De REST-caches staan in transients en zijn te wissen via de beheerpagina.

## Privacy

De plugin slaat geen bezoekersgegevens op en gebruikt geen analytics. Stemlijsten en favorieten staan in de WordPress-database (user meta), de spoilerstand en layout in de browser (`localStorage`). Voor albumhoezen en de NPO-stream worden verzoeken vanaf de server of browser gedaan naar NPO/iTunes; er gaan geen gebruikersnamen mee.

## Credits en herkomst

- **Home Assistant-versie (oorspronkelijk project):** *Top 2000* door **Quevinsta**, <https://github.com/Quevinsta/home-assistant-top2000>. MIT-licentie, copyright (c) 2026 Quevinsta. Deze plugin volgt de kaarten en functionaliteit van die versie 1.9.7.
- **WordPress-port:** **CyberJan**, <https://git.cyb3rjan.com/CyberJan/npo-top2000>.

De WordPress-plugin valt onder GPL-2.0-or-later; de MIT-licentie van het oorspronkelijke project staat in [THIRD-PARTY-LICENSES.md](THIRD-PARTY-LICENSES.md).

## Licentie

GPL-2.0-or-later. Zie [LICENSE](LICENSE).
