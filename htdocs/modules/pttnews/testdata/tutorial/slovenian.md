# PTT News: Vodnik po večjezični vsebini v XOOPS 2.8.0

## 1. del — Kako XOOPS 2.8.0 obravnava več jezikov

XOOPS je vedno ločil *jezik vmesnika* od *vsebine*. Razumevanje te ločitve je ključ do vsega ostalega v tem vodniku.

### 1.1 Dve različni vrsti "jezika" v XOOPS

XOOPS 2.8.0 dejansko obravnava jezik na dveh neodvisnih ravneh:

1. **Jezikovni paketi vmesnika (UI)** — statični, na datotekah temelječi prevodi oznak, gumbov in sistemskih sporočil. Ti se nahajajo pod `language/<code>/` znotraj jedra XOOPS in znotraj vsakega modula, kot navadne datoteke PHP, polne konstant `define('_NEKI_KLJUC', 'Neko besedilo');`. Jezik vmesnika obiskovalca je izbran enkrat (s konfiguracijo spletnega mesta, nastavitvijo brskalnika/seje obiskovalca ali parametrom poizvedbe `language`), in vsaka konstanta `_NEKI_KLJUC`, uporabljena kjer koli na strani, se razreši iz tega enega paketa. To je tisto, kar večina ljudi misli z "prevajanjem XOOPS", in to je tisto, kar zagotavljajo paketi modulov, kot so `admin.php`, `main.php` in `modinfo.php`.

2. **Jezikovna območja vsebine (content locales)** — jezik(i), v katerem je napisan kos *podatkov* (članek, kategorija, opis izdelka). To nima nobene zveze s tem, kateri jezikovni paket vmesnika je nameščen. Nemško govoreči obiskovalec lahko brska po spletnem mestu, katerega vmesnik je v angleščini, medtem ko bere članek, ki obstaja samo v francoščini in nemščini. XOOPS 2.8.0 ne rešuje tega problema na ravni jedra — to je zadeva vsakega posameznega modula, in to je natanko tisti problem, ki ga vzorec **Vzporedne prevajalske tabele (Parallel Translation Tables, PTT)** obstaja za reševanje.

Zamenjava teh dveh je najpogostejša napaka pri dodajanju "večjezične podpore" modulu: namestitev poljskega jezikovnega paketa vmesnika modulu **ne** daje zmožnosti shranjevanja poljske različice novičarskega članka. Za to je potreben PTT.

### 1.2 Tradicionalni (zastareli) pristop: oglate oznake xLanguage

Pred PTT so mnogi moduli XOOPS shranjevali večjezično vsebino tako, da so vsak jezik združili v eno samo besedilno polje z uporabo oglatih oznak, na primer:

```
[en]Hello[/en][de]Hallo[/de][fr]Bonjour[/fr]
```

Ob upodabljanju je pomočnik (xLanguage) preiskal niz, poiskal blok, ki se je ujemal s trenutnim jezikom vmesnika, in prikazal samo ta blok. To deluje, vendar ima resnične stroške: vsaka vrstica raste z vsakim dodanim jezikom, ni načina, da bi vedeli, kateri jeziki so dejansko prisotni, ne da bi razčlenili celoten niz, indeksiranje baze podatkov in iskanje po celotnem besedilu v enem samem jeziku sta nemogoča, dodajanje popolnoma novega jezika pa pomeni urejanje vsake obstoječe vrstice namesto preprostega vstavljanja novih. `Xmf\Ptt\XLanguageParser` obstaja posebej za branje te zastarele oblike oglatih oznak, da je mogoče migrirati stran od nje.

### 1.3 Sodobni pristop: Vzporedne prevajalske tabele (PTT)

PTT razdeli vsako prevedljivo *stvar* na dve tabeli:

- **Osnovno tabelo (base table)**, ki vsebuje vse, kar je jezikovno nevtralno: številčni ID, slug/URL ključ, časovne žige, status objave in tuje ključe do drugih osnovnih tabel. Za vsako "stvar" obstaja natanko ena osnovna vrstica, ne glede na to, v koliko jezikov je bila prevedena.
- **Prevajalsko tabelo (translation table)**, ki vsebuje vse, kar *je* jezikovno specifično: naslov, povzetek, telo besedila, SEO naslov/opis. Za vsak par (osnovna vrstica, locale) obstaja ena prevajalska vrstica — toliko vrstic, kolikor imate prevodov, in niti ene več.

Obe tabeli sta povezani prek ID-ja osnovne vrstice in stolpca `locale`, `UNIQUE KEY` nad `(base_id, locale)` pa zagotavlja, da nikoli ne morete po nesreči shraniti dveh konkurenčnih prevodov za isti jezik. Dodajanje 33. jezika modulu, zgrajenem na ta način, ne stane nič sprememb sheme in nič sprememb obstoječih vrstic — gre preprosto za nove prevajalske vrstice.

Pri branju **veriga rezervnih možnosti (fallback chain)** odloči, katera prevajalska vrstica se dejansko pokaže obiskovalcu: najprej poskusi natančno locale, ki ga je zahteval obiskovalec; če ta ne obstaja, poskusi osnovni jezik tega locale (npr. `de` za zahtevo `de_AT`); če še vedno ne obstaja, se vrne na konfiguriran privzeti jezik modula, nato na privzeti jezik spletnega mesta, in nazadnje na trdo kodirano zadnjo možnost (`en_US`). Obiskovalec vedno vidi *nekaj* smiselnega namesto praznega polja, urednikom pa nikoli ni treba prevesti vsega v vsak jezik pred objavo.

## 2. del — Modul PTT News: arhitektura in obnašanje med izvajanjem

`pttnews` je resnična referenčna implementacija PTT v XOOPS 2.8.0 — majhen novičarski modul (kategorije in članki), zgrajen posebej za predstavitev vzorca od začetka do konca, skupaj z minimalnim modulom `pttdemo`.

### 2.1 Shema podatkovne baze

`pttnews` definira pet tabel (glejte `sql/mysql.sql`):

| Tabela                  | Vloga                                                        |
|-------------------------|-------------------------------------------------------------|
| `pttnews_category`      | Osnovna tabela za kategorije: `category_id`, `slug`, časovni žigi |
| `pttnews_category_tr`   | Prevodi kategorij: `category_id`, `locale`, `title`, `description` |
| `pttnews_article`       | Osnovna tabela za članke: `article_id`, `category_id`, `slug`, `is_published`, `publish_at`, časovni žigi |
| `pttnews_article_tr`    | Prevodi člankov: `article_id`, `locale`, `title`, `summary`, `body`, `meta_title`, `meta_description` |
| `pttnews_locale`        | Lasten **register jezikov vsebine** modula (glejte spodaj)  |

Obe prevajalski tabeli imata `UNIQUE KEY (parent_id, locale)`, natanko tako, kot je opisano v 1.3. delu, obe pa uporabljata stolpec `locale`, razširjen na `VARCHAR(35)`, da lahko vsebuje popolne oznake BCP-47, kot sta `pt_BR` ali `zh_Hant`, ne le dvočrkovne kode.

### 2.2 Register jezikov vsebine (`pttnews_locale`)

To je del, ki presega minimalni vzorec PTT, in je srce tega, kako `pttnews` upravlja, *kateri* jeziki vsebine obstajajo. Namesto da bi trdo kodiral seznam locale-jev, `pttnews` hrani lastno registrsko tabelo: `locale_id`, `tag`, `native_name`, `fallback_tag`, `is_enabled`, `weight`.

Ta register je namenoma neodvisen od tega, kateri jezikovni paketi vmesnika XOOPS so nameščeni. Skrbnik spletnega mesta lahko omogoči "bolgarski" jezik vsebine za članke, tudi če za sam `pttnews` ni nameščen noben bolgarski jezikovni paket vmesnika — obiskovalci bi potem brali telo bolgarskih člankov znotraj angleškega (ali drugega) okvira za skrbništvo/vmesnik. `ContentLocaleRepository::all()` dejansko navzkrižno preveri nameščene pakete vmesnika (prek `InstalledLanguagePackDiscovery`, z vrnitvijo na pregledovanje `language/*/global.php`, če ta storitev ni na voljo) izključno za to, da vsako vrstico označi z `ui_pack_available`, kot namig urednikom — nikoli kot omejitev, kateri jeziki vsebine so dovoljeni.

`ContentLocaleService` je mesto, kjer živijo pravila registra:

- **`select()`** izbere eno najboljšo locale za takojšnje upodabljanje, tako da po vrsti poskusi: zahtevano oznako, osnovni jezik zahtevane oznake, konfigurirano privzeto vrednost modula, privzeto vrednost spletnega mesta in nazadnje trdo kodirano `en_US`.
- **`chain()`** zgradi *celoten* urejen rezervni seznam namesto enega zmagovalca — uporablja se povsod, kjer mora vmesnik zaporedoma poskusiti več prevajalskih vrstic (na primer pri upodabljanju seznama, kjer ima lahko vsak članek na voljo drug dejanski jezik).
- **`assertNoFallbackCycles()`** ob konstrukciji preide verigo `fallback_tag` vsake vrstice in vrže izjemo, če se dve locale vračata druga na drugo, s čimer prepreči, da bi neskončna zanka kdaj dosegla plast upodabljanja.
- **`editorState()`** natančno izračuna, katere vrstice locale naj prikaže urejevalni obrazec: vsak locale, ki že ima shranjen prevod, plus kateri koli locale, ki ga skrbnik trenutno aktivno dodaja, pri čemer še vedno omogoča urejanje predhodno uporabljenega locale, tudi potem ko ga skrbnik onemogoči ali odstrani iz registra (`editorRows()` sintetizira nadomestno vrstico z oznako `is_removed` za osirotele prevode, da uredniki nikoli ne izgubijo dostopa do vsebine, ki je tehnično "nevidna" za nova urejanja).

`ContentLocaleContext::fromRequest()` je edina vstopna točka, ki jo uporablja večina strani na sprednjem koncu: naloži register, razreši privzeto vrednost modula in privzeto vrednost spletnega mesta, prebere morebitno prepisovanje parametra poizvedbe `locale` in vrne en nespremenljiv objekt, ki nosi razrešeno oznako locale plus pomožno metodo `links()`, ki ustvari za upodabljanje pripravljeno preklopnico jezikov (ena povezava za vsak omogočen locale, pravilno označena kot `active`, s `direction`, ki je že razrešen prek `Xmf\I18n\Direction` za jezike, ki se pišejo od desne proti levi, kot so arabščina, hebrejščina in perzijščina).

### 2.3 Branje prevedene vsebine

`Repository\NewsRepository` je mesto, kjer se osnovne vrstice povežejo s prevajalskimi vrsticami. Tipične metode branja sprejmejo zahtevano locale, jo razrešijo prek `ContentLocaleService` in izvedejo `LEFT JOIN` na prevajalski tabeli po `(id, locale)`, pri čemer se, kadar natančna povezava ne da vrstice, vrnejo na naslednjo locale v verigi — enaka rezervna logika, kot je opisana v 1.3. delu, konkretno uporabljena za `pttnews_article_tr` in `pttnews_category_tr`.

`ContentPresenter` nato vzame surovo povezano vrstico in jo spremeni v nekaj, kar lahko predloga neposredno uporabi: zgradi URL-je člankov/kategorij (pri čemer ohrani razrešeno `locale` kot parameter poizvedbe, da obiskovalec, ki je izrecno izbral jezik, nadaljuje brskanje v njem), nastavi `html_locale` (oznaka locale s podčrtaji, spremenjenimi v vezaje, kot to zahteva atribut HTML `lang`), razreši `direction` besedila za atribut predloge `dir="ltr|rtl"`, očisti telo članka prek XOOPS-ovih `MyTextSanitizer` in `HtmlSanitizer::purify()`, ter oblikuje časovni žig objave.

`ArticleCoverageMatrix` zgradi podatke za nadzorno ploščo skrbništva "pokritost s prevodi": za vsak članek in vsako registrirano locale poroča, ali prevajalska vrstica dejansko obstaja, in ustvari za uporabo pripravljen URL za urejanje za točno tisto celico članek/locale — konkretno implementacijo skrbniškega vzorca "Translation Matrix" (ena vrstica na vsebinski element, en stolpec na locale).

### 2.4 Urejanje prevedene vsebine

`Form\ArticleForm`, `Form\CategoryForm` in `Form\LocaleFieldset` gradijo zaslone za urejanje v skrbništvu. Namesto enega samega ravnega obrazca je zaslon za urejanje članka sestavljen iz osnovnih polj (slug, kategorija, status/datum objave) plus ponavljajočega bloka **fieldset locale** — en blok za vsak locale, ki je trenutno v igri za ta članek, ki ga ustvari `ContentLocaleService::editorState()`. Shranjevanje pošlje eno posodobitev osnovne tabele plus en upsert za vsako oddano prevajalsko vrstico (vstavitev, če `(article_id, locale)` še ne obstaja, posodobitev, če obstaja — enak korak "upsert v prevajalsko tabelo", opisan splošno v vodniku za migracijo PTT).

### 2.5 Namestitev, posodobitev in vzorčni podatki

`SchemaManager` je lastnik življenjskega cikla podatkovne baze modula. `ensure()` se pokliče tako ob novi namestitvi kot ob vsaki posodobitvi modula: prebere `sql/mysql.sql`, primerja izjave CREATE TABLE z `information_schema`, da ugotovi, katerih pet tabel dejansko manjka, in ustvari samo te — kar naredi posodobitve idempotentne in neuničujoče za obstoječe podatke. Ko se ustvarja sama tabela `pttnews_locale` (nova namestitev ali posodobitev z različice modula pred registrom), `ensure()` prek `ContentLocaleRepository::seedDefaultsIfEmpty()` prav tako zaseje pet vgrajenih privzetih vrednosti (angleščina, nemščina, arabščina, francoščina, španščina) in ločeno pokliče `seedMissingStoredLocales()`, da zagotovi, da če za locale, ki še nima vnosa v registru, že obstajajo prevajalske vrstice, se ta locale samodejno doda v register, namesto da bi tiho postal nedostopen urednikom. `ensureLocaleWidth()` poleg tega razširi vsak najden ožji zastareli stolpec `locale` na trenutni `VARCHAR(35)`, tako da lahko starejše namestitve odslej varno prejemajo oznake BCP-47.

`loadSamplesIfEmpty()` je dejanje "Naloži vzorčno vsebino", prikazano na nadzorni plošči skrbništva (konstante `_AM_PTTNEWS_SAMPLE_*` v `admin.php`): naloži majhen fiksen nabor demonstracijskih kategorij in člankov, prevedenih v pet vgrajenih locale-jev, iz datotek fixture YAML pod `testdata/` — vendar le, če so vse tabele modula še vedno popolnoma prazne, tako da nikoli ne more prepisati resnične vsebine.

## 3. del — Pretvorba lastnega modula v arhitekturo PTT

Na visoki ravni je premik obstoječega modula iz enojezičnega (ali zastarelega, na oglatih oznakah temelječega) shranjevanja na PTT sestavljen iz šestih korakov:

1. **Razdelite svojo shemo.** Za vsako tabelo, ki trenutno meša strukturne in prevedljive stolpce, ustvarite novo tabelo `<tabela>_tr`, ki vsebuje samo prevedljive stolpce plus `locale`, in dodajte `UNIQUE KEY (parent_id, locale)` (s `FOREIGN KEY ... ON DELETE CASCADE` nazaj na osnovno tabelo, če vaš pomnilniški mehanizem to podpira). Preostale stolpce osnovne tabele pustite kot čisto strukturo: ID-je, sluge, datume, statusne zastavice, tuje ključe.
2. **Modelirajte obe polovici v kodi.** Osnovni razred domene plus prevajalski razred z `setTranslation()`/`getTranslation(string $locale)`, ki zrcali delitev base/`_tr` v `pttnews`, preprečuje, da bi ti dve skrbi uhajali druga v drugo.
3. **Dodajte prevajalsko skladišče (repository).** Ena metoda za `upsert()` prevajalske vrstice (vstavi-ali-posodobi na edinstvenem ključu `(parent_id, locale)`) in ena za `findExact()` ene same vrstice — to je vse, kar plast trajnosti potrebuje za podporo polnega CRUD nad prevodi.
4. **Razrešite locale na enak način kot `pttnews`.** Bodisi neposredno ponovno uporabite `ContentLocaleService`/`ContentLocaleContext`, če je vaš modul lahko odvisen od `pttnews`, bodisi v svojem modulu ponovite iste tri zamisli: majhen register omogočenih jezikov vsebine z rezervnimi oznakami in utežmi, par `select()`/`chain()` za razrešitev enega locale v primerjavi s celotnim rezervnim seznamom, ter zaznavanje ciklov na `fallback_tag`. Kakor koli že, `Xmf\Ptt\LocaleFallback::chain()` je na voljo kot splošen, od modula neodvisen gradnik, če ne potrebujete polne registrske tabele.
5. **Enkrat migrirajte zastarelo vsebino, nato jo obdržite kot varnostno mrežo.** Če vaš modul trenutno hrani vsebino z oglatimi oznakami xLanguage, jo v enkratnem migracijskem skriptu poženite skozi `Xmf\Ptt\XLanguageParser`, da napolnite novo prevajalsko tabelo, vendar obdržite stari stolpec na mestu (samo za branje) vsaj eno izdajo, pri čemer se nanj vrnete le, kadar še ne obstaja nobena prevajalska vrstica PTT — nikoli ne izbrišite zastarelih podatkov, dokler niste prepričani, da so bile vse vrstice migrirane.
6. **Nazadnje posodobite svoj vmesnik za skrbništvo.** Dodajte pregled v slogu "Translation Matrix" (ena vrstica na element, en stolpec na locale, à la `ArticleCoverageMatrix`) in ponavljajoč se blok fieldset locale na vsakem obrazcu za urejanje (à la `Form\LocaleFieldset`), tako da lahko uredniki na prvi pogled vidijo pokritost in dodajo manjkajoč prevod, ne da bi ga morali iskati.

Modul `pttdemo` je minimalni okvir, ki prikazuje korake 1-4 izolirano, s skoraj nobeno drugo logiko, ki bi odvračala pozornost od njih; `pttnews` (ta modul) je realistična različica s kategorijami, članki, nadzorno ploščo za skrbništvo, vzorčnimi podatki in registrom jezikov vsebine, plastovito nadgrajenim nad njimi; vodnik za razvijalce (`docs/PTT_Migration_Guide.md`) plus vodnik za prevajalce (`docs/Translators_Guide.md`), ki sta priložena temu modulu, pa pokrivata isto področje z vidika razvijalca oziroma prevajalca. Branje vseh treh skupaj je najhitrejša pot do pretvorbe resničnega modula.
