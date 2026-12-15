=== Top 2000 Control Center ===
Contributors: cyb3rjan
Tags: npo radio 2, top 2000, dashboard, radio
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 2.4.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Donker dashboard voor NPO Radio 2: wat er nu draait, het programma, de countdown, ranglijstvoortgang, favorieten, zoeken en inzichten uit de Top 2000-lijst.

== Description ==

Het paneel heeft dezelfde functies en kaarten als de Home Assistant-versie van Quevinsta (https://github.com/Quevinsta/home-assistant-top2000):

* **Nu op de radio**: live status, stream, hoesafbeelding, rank en historie.
* **Radioprogramma**: lopend programma met voortgangsbalk en wat hierna komt.
* **Countdown**: dagen, uren, minuten en seconden, en tijdens de uitzending de tijd tot het einde.
* **Volgende nummers** (1 tot 50, instelbaar) en **Recent afgespeeld**.
* **Tickerbalk** (aan of uit in de instellingen): scrolt tijdens de uitzending het huidige nummer en de volgende vijf noteringen, en schuift automatisch door zodra het volgende nummer speelt.
* **Ranglijstvoortgang**: gedraaid, resterend en percentage.
* **Live tijdlijn**: waargenomen noteringen met paging.
* **Dagplanning**: officieel NPO-uitzendschema per uur (25 t/m 31 december), met terugval op schattingen, dagkiezer en paging.
* **Mijn stemlijst**: NPO-link of eigen lijst, afvinken, teller, afstand tot nu, verwachte tijd, max 10 lijsten en 35 nummers.
* **Favorieten** en **Favorietenlijsten** (artiesten en nummers), met het huidige nummer toevoegen.
* **Ranglijst zoeken**: op artiest, titel of nummer met historie en details per notering.
* **Top 2000 Insights**: artiesten, decennia, stijgers, dalers, nieuw en verdwenen, per jaargang.
* **Artiest in cijfers** en **notering-detail** als popup.
* **Servermonitoring**.
* **Weergaveopties**: spoiler-vrij, compacte weergave, volledig scherm met eigen indeling en vier voorinstellingen, indeling per apparaat bewerken (verbergen, volgorde, aantallen), exporteren en importeren.
* **Testmodus** voor beheerders zolang de uitzending nog niet loopt.

Gebruik de shortcode `[top2000]`, het blok "Top 2000 Control Center" of de widget.

Onder **Instellingen, Top 2000** zit een beheerpaneel zoals in de Home Assistant-add-on: een tabel met alle jaartallen en hun status, knoppen om de officiele edities van NPO Radio 2 op te halen (xlsx of xls, ook het oude .xls-formaat), alle ontbrekende edities in een keer, de historische database 1999 tot en met 2025, en een knop die de lijst van dit jaar zoekt zodra hij online staat. In december kijkt de cron elke vijf minuten of de nieuwe lijst er is en importeert hem dan vanzelf. Een eigen bestand uploaden kan ook: de database-xlsx met sheets als "Notering 2025", een officieel .xls of .xlsx, of een csv met `positie;artiest;titel;jaar`.

Favorieten en de stemlijst worden per ingelogde gebruiker opgeslagen. Zoeken en inzichten werken zonder lijst-import niet, de live-blokken wel.

== Installation ==

1. Plugins, Nieuwe toevoegen, Plugin uploaden, zip kiezen.
2. Activeren.
3. Instellingen, Top 2000: ranglijst importeren.
4. `[top2000]` in een pagina of bericht, of het blok plaatsen.

== Frequently Asked Questions ==

= Werkt het ook zonder geimporteerde lijst? =

Ja, de live-blokken (nu op de radio, programma, countdown, recent) werken altijd. Inzichten, zoeken, favorieten en de voortgang vragen om een geimporteerde lijst.

= Waar komt de data vandaan? =

Van de publieke endpoints van NPO Radio 2 (`/api/tracks` en `/api/broadcasts`), met een transient-cache van 45 seconden, instelbaar van 15 tot 600, en een WP-Cron die de cache elke vijf minuten warm houdt en bijhoudt wat er gedraaid is.

= Verstuurt de plugin iets naar buiten? =

Alleen de opvragingen bij nporadio2.nl en, als je op Luisteren klikt, de audiostream van NPO. Geen tracking, geen externe scripts, geen cookies.

== Credits ==

De Home Assistant-versie waarop deze plugin is gebaseerd is gemaakt door Quevinsta:
https://github.com/Quevinsta/home-assistant-top2000 (MIT-licentie, copyright (c) 2026 Quevinsta).
Deze WordPress-port is gemaakt door CyberJan.

== Changelog ==

= 2.4.0 =
* Officieel NPO-uitzendschema 2026: alle 2000 noteringen in 168 uurblokken, gebruikt in dagplanning, ranglijst zoeken, notering-detail en stem- en favorietenlijsten. Terugval op schattingen als het schema ontbreekt.
* Dagplanning groepeert noteringen per uitzenduur.
* Volledig scherm heeft een eigen, apart opgeslagen indeling met vier voorinstellingen: Standaard, Lange speellijst, Albumhoes centraal en Compact overzicht.
* Hoesgrootte, tekstgrootte, bovenbalk aan of uit en automatisch passende volgende nummers zijn instelbaar. Kaarten zijn in de layoutmodal ook te verslepen.
* Bijgewerkt naar de functionaliteit van de Home Assistant-versie 1.9.6 en 1.9.7.

= 2.3.0 =
* Tickerbalk toegevoegd: aan of uit in de instellingen, toont tijdens de uitzending het huidige nummer en de volgende vijf noteringen.
* De ticker volgt de live streammetadata en schuift automatisch door wanneer het volgende nummer begint. Tijdens praten, nieuws of reclame blijft het laatst gedraaide nummer staan.

= 2.2.2 =
* "Nu op de radio" leest nu rechtstreeks de live streammetadata (ICY StreamTitle) van de Icecast-stream, net als de Home Assistant-versie. De NPO-playlist-API loopt bij nummerwissels achter.
* Tijdens praatprogramma's, nieuws en reclame toont de kaart het programma in plaats van een oud nummer.

= 2.2.1 =
* Volumeschuif in "Nu op de radio" werkt nu op het slepen zelf (input-event) in plaats van alleen op klikken.
* Gekozen volume wordt onthouden en springt niet meer terug naar 50% bij het verversen van de kaart.

= 2.2.0 =
* Zelfde functies en kaarten als de Home Assistant-versie 1.9.5.
* Nieuwe kaarten: Volgende nummers, Live tijdlijn, Dagplanning, Mijn stemlijst, Favorietenlijsten, notering-detail en artiest in cijfers.
* Weergaveopties: spoiler-vrij, compacte weergave, volledig scherm, indeling per apparaat bewerken, exporteren en importeren.
* Testmodus voor beheerders en feestdagthema's.
* Extra REST-routes en een cron per minuut voor de live-tijdlijn.

= 2.1.2 =
* Oude tellingen van voor de uitzending worden automatisch gewist.

= 2.1.1 =
* Nummers tellen alleen als gedraaid tijdens de uitzending (25 december tot 1 januari).
* Laatste vijf noteringen toont de werkelijk gedraaide nummers, niet de onderkant van de lijst.
* Lijst van dit jaar zoeken gebruikt ook de chart-API van NPO Radio 2.

= 2.1.0 =
* Beheerpaneel in de admin met alle jaartallen en hun status.
* Officiele lijsten ophalen bij NPO Radio 2, inclusief het oude xls-formaat.
* Historische database 1999 tot en met 2025 met een knop importeren.
* Automatische controle in december, de nieuwe lijst wordt vanzelf geimporteerd.

= 2.0.0 =
* Control Center-indeling met donker thema, drie kolommen en dezelfde blokken als het HA-paneel.
* Lijstimport (xlsx met meerdere edities of csv) in een eigen tabel.
* Inzichten per artiest en decennium, stijgers en dalers, paginering.
* REST-routes voor zoeken, inzichten, favorieten en de stemlijst.
* Doorlopende ranglijstvoortgang over de uitzendweek.

= 1.0.0 =
* Eerste versie: kaartje met now playing, programma, afteller en recent gedraaid.
