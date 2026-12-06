# Automatisk genfakturering

Funktionen ligger under **Indstillinger → Salg → Ordrer & priser → Automatisk genfakturering**. Den er slået fra efter installation og kræver PostgreSQL. Denne ændring er forberedt til redesign; den installerer ingen cronopgave og aktiverer ingen regnskaber.

## Indstillinger og afsendelse

De seks valg svarer til dialogen Genfakturer: originalt ordrenummer, komplet fakturering, forvalgt fakturadato, opdatering af priser, opdatering af varetekster og rydning af den gamle genfaktureringsdato. Intervallet beregnes med den eksisterende `find_nextfakt()` ud fra fakturadato og næste genfaktureringsdato, inklusive ultimo.

Derudover vælges en startdato og et dagligt tidspunkt i Europe/Copenhagen. Startdatoen afgrænser de genfaktureringsdatoer, der må behandles; standarden er i dag. En tidligere startdato kan medtage gamle perioder. En kørsel behandler højst 100 klargjorte fakturaer og 100 ventende afsendelser. Den efterfølgende faktura kan blive kandidat i en senere kørsel, hvis endnu en periode allerede er nået.

Uden komplet fakturering oprettes kladder. Komplet fakturering opretter, leverer og bogfører fakturaen, også hvis almindelige fakturaer ellers afventer samlet bogføring. Eksisterende kladder færdiggøres ikke ved at ændre indstillingen.

| Fakturaens metode | Automatisk handling | Vist resultat |
| --- | --- | --- |
| E-mail | Eksisterende PDF-/mailmotor og regnskabets mailformat | Afsendt ved bekræftet mailresultat |
| Link / Stripe | Eksisterende betalingslink eller varsel om kortbetaling; tilmelding og fakturadato kontrolleres som ved manuel genfakturering | Afsendt ved bekræftet mailresultat |
| Digitalt / NemHandel | Eksisterende EasyUBL-klient, modtagervalidering og svarfortolkning | Overdraget til udbyder; digital status vises separat |
| OIOUBL | Eksisterende XML-generator og regnskabets konfigurerede FTP/FTPS-destination | Overdraget til udbyder efter bekræftet upload |
| PBS | Eksisterende, låste PBS-leverance | Lagt i leverance; eksport/afsendelse sker i PBS-forløbet |
| PDF, PDF-tekst, lokal print mv. | Bogføring; ingen fysisk print eller ekstern afsendelse | Afventer manuel afsendelse |

Almindelig fakturamail og e-faktura kræver ingen Stripe-aftale. Stripe-opkrævninger håndteres fortsat af det eksisterende betalingsjob; genfaktureringen foretager ikke selv korttræk.

## Drift

Efter installation via den normale opdatering kan administratoren tilknytte én eksplicit navngiven konto:

```sh
php /path/to/saldi/tools/reinvoice_due.php --db=ledger_name --host=ssl3.saldi.dk --dry-run
php /path/to/saldi/tools/reinvoice_due.php --db=ledger_name --host=ssl3.saldi.dk
```

Kør som webserverens bruger med samme kodeplacering, værtsnavn og filrettigheder som webinstallationen. `--host` skal være mailservernavnet, som webinstallationen bruger. Kør eksempelvis hvert 15. minut; jobbet venter selv til det valgte tidspunkt. Det gennemløber aldrig alle regnskaber. `--dry-run` slår databaseskrivning fra og viser kun indstillinger/kandidater. Exit 2 betyder fejl i kørslen; læs JSON-resultatet og indstillingernes fejlliste.

Kontrollér også stderr ved dry-run: en vellykket JSON-status udelukker ikke advarsler fra filsystemet. Ved `Untrusted shared-file parent` skal en administrator følge [runtime-permissions.md](runtime-permissions.md), inklusive de overordnede mapper og eksisterende filer i installationens `temp`. En fælles webrod må ikke ændres rekursivt; vurder først, hvilke udviklere og installationer der bruger den. Flyt ikke kun cronjobbet til en anden mappe, og skjul ikke advarslen: web og CLI skal bruge den samme betroede filopsætning.

Fakturamail uden ekstra bilag kræver ingen FTP-opsætning. Mailmotoren bruger dokumentlageret eller lokale bilag, når de findes, og forsøger kun det gamle FTP-opslag, hvis en FTP-vært er konfigureret.

Opsætningen bindes til maskine, kodeplacering og database. Når værtsnavn, kodeplacering eller databasenavn ændres, er kopien inaktiv, indtil indstillingen gemmes på den nye installation. Databaseserveren indgår ikke i bindingen: en gendannelse på en anden PostgreSQL-server med samme værtsnavn, kodeplacering og databasenavn kan derfor stadig være aktiv. Stop altid worker/cron før en sådan gendannelse, og slå automatisk genfakturering fra i det gendannede regnskab, før test eller genstart. Digitalt kræver allerede oprettet virksomhed og API-nøgle hos EasyUBL. Hvis EasyUBL stadig skal opdatere virksomhedens oplysninger, bruges installationens offentlige HTTPS-adresse fra `settings` (`var_grp=easyUBL`, `var_name=public_base_url`), med Stripe-installationens `public_base_url` som fallback. URL’en skal indeholde den rigtige installationssti; en manglende URL stopper kandidaten før bogføring. OIOUBL kræver de eksisterende afsendelsesoplysninger. Funktionen opretter ingen nye udbyderkonti.

Alle manuelle genfaktureringer af det aktiverede regnskab skal bruge denne version eller en nyere. En anden, ældre installation på samme database kender ikke periodebeskyttelsen. Test derfor automatisering i et særskilt regnskab før brug på en database, som også betjenes fra live eller en anden branch.

## Dubletter, fejl og sporbarhed

Kopiering, bogføring, ændring af originalens dato og registrering af `(source_id, due_date)` gemmes i samme transaktion. Den manuelle Genfakturer-dialog bruger samme beskyttelse. At bevare originalens dato eller slette en ny kladde åbner ikke perioden igen.

I en manuel batch rulles kun den fejlede kandidat tilbage. Tidligere færdige fakturaer bevares, og siden viser et link til at sende/udskrive dem. Den fejlede kilde beholder sin dato og kan forsøges igen, når årsagen er rettet. Lagerreservationer skal tilhøre samme vare og variant som fakturalinjen.

En dansk EAN/GLN-modtager uden brugbart CVR-nummer stoppes før automatisk bogføring; ordren kan bruge CVR-nummeret fra debitorkortet. Manuel OIOUBL-eksport uden afsendelsesopsætning tilbyder fortsat XML-filen. Et download starter ikke et afsendelsesforsøg og ændrer ikke fakturaens afsendelsesstatus.

Afsendelsen starter først efter commit. Et vedvarende forsøg registreres før mail/udbyderkontakt. Efter timeout eller afbrydelse sendes der ikke automatisk igen. En bruger med skriveret kan kontrollere SMTP-/udbyderlog og enten godkende et nyt forsøg på den samme faktura eller registrere den som afsendt. Handlingerne logges i `reinvoicing_events`. Der slettes ingen bilag eller historik ved pause eller genforsøg. Historikken viser de 100 seneste forløb samt alle ældre afsendelser, der stadig kræver afklaring.

Ved deaktivering bevares fakturaerne, og ventende afsendelser sættes på pause. En allerede igangsat afsendelse kan færdiggøres. Parallelle job udelukkes med en regnskabslås; almindelig mail, Digitalt og OIOUBL afviser manuel afsendelse af en automatisk faktura med uafklaret status. En faktura, der afventer manuel afsendelse, reserveres under den samme lås før mail/Digitalt/OIOUBL og får sit resultat registreret. Et usikkert link-mailresultat udløser ingen ekstra PDF-mail. PBS-eksport og tilføjelse til køen bruger samme lås, så en faktura, der kommer under eksporten, først tilføjes efter leverancens afslutning.

## Validering og review

Automatiserede tests bruger friske UUID-ejede testdatabaser i en netværksisoleret testcontainer. Testene dækker:

- Authentificeret indstillingsside, seks valg, PRG, CSRF, skriverettigheder og skiftet regnskab.
- Standard fra, kopieret installation, tidspunkt, startdato, lukkede år og ugyldige datoer.
- Priser, tekster, ordrenummer, ultimo, engangslinjer, beløbsrabat og omvendt betalingspligt.
- Manuel/automatisk periodebeskyttelse, gentagen kørsel, slettet kladde og parallel joblås.
- Manuel batch med bogføringsfejl, rollback med begge datovalg, genforsøg og bevaret afsendelseslink til tidligere færdige fakturaer.
- Varevarianter med korrekt indkøbsparti, lager kun på en anden variant og forkert eksisterende reservation. Beholdning trækkes én gang, også ved levering fra to lagre; en retur på det oprindelige parti lægger varerne tilbage én gang.
- OIOUBL-download uden afsendelsesforsøg samt CVR-kontrol før bogføring med fallback til debitorkort og uden ændring af reglerne for udenlandske modtagere.
- Rollback efter gennemført bogføring, balancerede posteringer og én åben post ved succes.
- Kommandolinjens dry-run samt reel automatisk bogføring med manuel PDF-afsendelse.
- Reel faktura-PDF med opfanget mailsender, usikker afsendelse, kontrolleret genforsøg og bekræftelse uden genafsendelse.
- Fakturamail uden bilagsopsætning eller med tom FTP-vært samt eksisterende lokale, dokumentbaserede og forberedte vedhæftninger; mailtransporten opfanges uden netværksadgang.
- PBS-kø uden dobbelt indsættelse og eksisterende regressionstests for Stripe, rykkere, mail og e-fakturafelter/svar.

Seneste lokale validering, 6. december 2026: 824 tests / 6.575 assertions i regressionen for genfakturering, Stripe, rykkere, bogføring, lager, mail, e-fakturering og testdatabasernes livscyklus, uden fejl eller fejlede tests. De 2 warnings kommer fra eksisterende tests, der med vilje får databasen til at afvise en rykkerbogføring; derudover 35 deprecations og 2 PHPUnit-deprecations i ældre kode. PHP 8.2: 13 målrettede mail-, installations- og parameter-tests / 100 assertions, uden fejl. Alle ændrede PHP-filer syntakskontrolleret med PHP 8.2; guardrails består mod `origin/redesign`.

Indstillingssiden er desuden kontrolleret i Chromium i et isoleret lokalt testregnskab: 7 switches, 9 hjælpeknapper placeret til højre, hjælp med hover/klik/tastatur/Escape, Gem og bevaring af valgene efter genindlæsning samt mobilvisning på 390 px. Testen er optaget; automatiseringen blev slået fra igen bagefter.

Ekstern levering til SMTP, EasyUBL, OIOUBL-FTP og Nets er **ikke afprøvet mod rigtige modtagere**. Til review i et særskilt testregnskab:

| Område | Manuel prøve før aktivering |
| --- | --- |
| Indstillinger / navigation | Find siden via Salg og søgning. Kontrollér danske felter, læserettigheder og at Gem alene ikke opretter fakturaer. |
| Kopiering / bogføring | Sammenlign kladde med manuel Genfakturer for hvert valg. Kontrollér moms, rabatter, fakturadato, næste dato og kontrolspor. |
| Almindelig mail / Stripe | Send kun til en aftalt testmodtager. Kontrollér PDF-layout/logo, virksomhedshilsen, betalingslink og korrekt modtager. Ingen korttræk som del af denne prøve. |
| E-faktura | Brug en aftalt testmodtager hos udbyderen. Kontrollér validering, faktisk modtagelse og senere digital status. |
| PBS / print | Kontrollér én køpost uden at sende leverancen; PDF må stå som manuel behandling. |
| Fejl / pause | Afbryd en testsending, kontrollér at den ikke gentages, og afklar den via indstillingerne. Slå fra og kontrollér, at allerede oprettede fakturaer bevares. |

Ændringen berører bogføring og migration og skal derfor gennemgås af Nicolai efter repositoryets reviewregler. CodeRabbit-fund skal håndteres før menneskeligt review. Merge til redesign kræver grøn CI og denne gennemgang. Prøver mod rigtige udbydere og modtagere gennemføres før aktivering til drift.
