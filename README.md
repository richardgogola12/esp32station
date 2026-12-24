# ESP32 DHT Station

Kompletný systém na meranie teploty a vlhkosti: **ESP32 + DHT11 → PHP/MySQL web (PWA) → Android widgety**.

```
esp32/     firmvér pre ESP32 (Arduino IDE)
web/       webová aplikácia (PHP 8, MySQL, Bootstrap 5, PWA, prihlásenie odtlačkom)
android/   Android aplikácia s 10 widgetmi (Android Studio, Kotlin, bez knižníc)
```

---

## 1. Web – inštalácia

1. Nahraj obsah priečinka `web/` na server, napr. do `/www_root_rgogola-wms_eu/esp32dth/`
   → aplikácia bude na `https://rgogola-wms.eu/esp32dth/`.
2. Skopíruj `config.example.php` ako `config.php` a doplň údaje k databáze.
   (`config.php` je v `.gitignore`, aby sa heslo nedostalo do verejného repozitára.)
3. Otvor v prehliadači `https://…/esp32dth/install.php` – vytvoria sa tabuľky s prefixom **`esp32dth_`**
   (alebo naimportuj `install.sql` cez phpMyAdmin). Potom **`install.php` zmaž**.
4. Zaregistruj sa. Ak nechceš ďalších používateľov, v `config.php` nastav `'allow_register' => false`.
5. Uisti sa, že adresár `storage/sessions/` je zapisovateľný (súbory session tejto aplikácie).

Požiadavky: PHP 8.0+ (pdo_mysql, openssl, mbstring), MySQL 5.7+/MariaDB 10.3+, Apache s `.htaccess`.
**HTTPS je nutné** pre prihlásenie odtlačkom prsta a pre PWA.

### Tabuľky
| Tabuľka | Obsah |
|---|---|
| `esp32dth_users` | používatelia, token pre widgety, interval obnovy widgetov |
| `esp32dth_devices` | zariadenia (identifikátor, názov, popis, umiestnenie, interval, korekcie, hash API kľúča) |
| `esp32dth_readings` | merania |
| `esp32dth_webauthn` | uložené odtlačky (passkeys) |
| `esp32dth_login_attempts` | ochrana proti hádaniu hesla |

### Bezpečnosť
- Heslá cez `password_hash` (bcrypt/argon), API kľúče a tokeny uložené iba ako SHA-256 hash (zobrazia sa len raz).
- CSRF tokeny na všetkých formulároch a POST požiadavkách, PDO prepared statements, výstup cez `htmlspecialchars`.
- Obmedzenie pokusov o prihlásenie (5 / 15 min na IP), rovnaký čas odozvy pre neexistujúce účty.
- Hlavičky CSP, X-Frame-Options, nosniff, HSTS (na HTTPS), `.htaccess` blokuje `config.php`, `includes/`, `storage/`, `install.sql`.
- **Session je izolovaná od ostatných aplikácií na serveri**: vlastný názov cookie `ESP32DTH_SID`, cookie platí len pre cestu aplikácie,
  vlastný adresár na session súbory, všetky dáta v `$_SESSION['esp32dth']`, regenerácia ID po prihlásení, timeout nečinnosti.
- API pre ESP32: overenie identifikátora + kľúča (`hash_equals`), validácia rozsahov, ochrana pred zahltením.

### Prihlásenie odtlačkom prsta
WebAuthn / passkeys bez externých knižníc. Aplikácia sama zistí, či zariadenie má snímač (alebo zámok obrazovky),
automaticky pomenuje zariadenie (model, systém, prehliadač) a doménu (RP ID). Na prihlasovacej stránke ponúkne uložený
odtlačok aj priamo v poli „meno“. Zapína sa v **Nastavenia → Prihlásenie odtlačkom prsta**.

### Umiestnenia zariadení (20 profilov)
Pri každom zariadení vyberieš, **kde je senzor**: obývačka, spálňa, detská izba, kuchyňa, kúpeľňa, pracovňa, pivnica, povala,
garáž, špajza, technická miestnosť, chladnička, skleník, zimná záhrada, terasa (krytá / na slnku), vonku (tieň / slnko),
strecha a záhrada s meteo štítom. Podľa toho sa celý systém správa inak:
- **Norma** – každé miesto má vlastný rozsah teploty a vlhkosti (napr. spálňa 17–21 °C, pivnica 5–15 °C / 50–75 %); dá sa prepísať vlastnými limitmi.
- **Hodnotenie a tipy** – vnútri komfort, pleseň, kondenzácia; vonku počasie (mráz, námraza, horúčava); skleník mráz a prehriatie; pri senzore na slnku upozornenie na skreslené hodnoty.
- **Poradca vetrania** – porovná absolútnu vlhkosť vnútri a vonku a povie, či sa oplatí vetrať.
- **Prehľad** – zariadenia sú rozdelené na Vonku / Polootvorené / Vnútri, súhrn ukazuje vonkajšiu teplotu (z najpresnejšieho vonkajšieho senzora) a priemer obytných miestností.
- **Hlásenia** – vznikajú až keď stav trvá dlhšie (kúpeľňa 60 min, technická miestnosť 10 min…), zobrazia sa na webe, vo widgetoch a ako notifikácia v telefóne.
- **Odporúčaný interval** merania a rady k umiestneniu senzora priamo vo formulári.

### Administrácia
Prvý zaregistrovaný používateľ je administrátor (ďalších vie určiť v Administrácii). Admin môže:
- spravovať používateľov (admin, zablokovať, nové heslo, zmazať), vypnúť registráciu,
- vidieť stav servera a štatistiky, mazať staré merania,
- **aktualizovať web z GitHubu** (richardgogola12/esp32station → Releases): pred aktualizáciou sa zálohujú súbory aj nastavenia v DB,
  `config.php` a `storage/` sa neprepisujú, pri chybe sa všetko vráti; staršiu verziu sa dá vrátiť ručne.
  Potrebné PHP rozšírenia: `curl` a `zip`. Pre súkromné repo nastav `update.github_token` v `config.php`.

### Porovnanie a zdieľanie
- **Porovnanie** – deň/týždeň/mesiac (alebo vlastné obdobia) oproti predchádzajúcemu: prekrytý graf, priemer/min/max a rozdiely.
- **Zdieľanie** – verejný odkaz len na čítanie (bez prihlásenia) pre vybrané zariadenia, s limitom histórie, platnosťou,
  možnosťou vypnúť a počítadlom zobrazení. Odkaz má tvar `share.php?t=…`.
- **Zaujímavosti** – porovnanie so včerajškom, pocitová teplota, absolútna vlhkosť a praktický tip (vetranie, riziko plesne/kondenzácie).

### PWA
Manifest, ikony, service worker (offline stránka, cache statických súborov). V Chrome: menu → *Inštalovať aplikáciu*
(alebo tlačidlo ⬇ v hornej lište).

---

## 2. ESP32

1. Arduino IDE → doska **ESP32 Dev Module**, knižnice **DHT sensor library** + **Adafruit Unified Sensor**.
2. Zapojenie: DHT11 `VCC → 3V3`, `GND → GND`, `DATA → GPIO 4`.
3. Na webe pridaj zariadenie (Zariadenia → Pridať). Kľúč a hotové riadky kódu nájdeš kedykoľvek
   na karte zariadenia cez tlačidlo **„API kľúč a kód“** (kľúč je v databáze uložený šifrovane – AES-256-GCM,
   tajný kľúč sa vytvorí v `storage/secret.key`, alebo ho nastav ako `app_secret` v `config.php`).
4. V `esp32/esp32_dht_station/esp32_dht_station.ino` vyplň `WIFI_SSID`, `WIFI_PASSWORD`, `API_URL`, `DEVICE_NAME`, `API_KEY` a nahraj.

Interval merania sa nastavuje na webe – ESP32 si ho prevezme z odpovede servera pri ďalšom odoslaní.

API: `POST /api/ingest.php`, hlavičky `X-Device-Name`, `X-Api-Key`, telo `{"temperature":21.5,"humidity":45}`.

---

## 3. Android widgety

1. Hotové APK sa po každom pushi zostaví cez GitHub Actions – stiahni **esp32dth-widgety.apk**
   z [Releases → latest](../../releases/latest/download/esp32dth-widgety.apk). (Alebo otvor `android/` v Android Studiu → *Build → Build APK(s)*.)
2. Nainštaluj APK do telefónu (povoľ inštaláciu z neznámych zdrojov) a raz otvor aplikáciu **DHT Widgety**.
3. Na webe: **Nastavenia → Android widgety → Vygenerovať token** → v telefóne ťukni na
   **„Nastaviť aplikáciu v tomto telefóne“** (alebo skopíruj adresu a token ručne).
4. Na ploche pridaj widgety (podrž prst → Widgety → DHT Widgety).

**Aktualizácie aplikácie:** pri každom spustení aplikácia skontroluje GitHub Releases a ponúkne novú verziu
(tlačidlo *Skontrolovať aktualizácie* / *Aktualizovať*). Po zapnutí telefónu kontroluje na pozadí a pošle upozornenie.
Pri prvej aktualizácii povoľ aplikácii „Inštalovať neznáme aplikácie“.
APK je podpísané stálym kľúčom `android/app/signing/release.keystore` (inak by sa nová verzia nedala nainštalovať cez starú).
Ak chceš vlastný tajný kľúč, nastav v GitHube secrets `KEYSTORE_FILE`, `KEYSTORE_PASSWORD`, `KEY_ALIAS`, `KEY_PASSWORD`.

**Voliteľné údaje vo widgete** (vyberáš pri pridaní widgetu, alebo v aplikácii v sekcii *Moje widgety*):
adresa / umiestnenie, aktuálny čas, aktuálny dátum, rosný bod a komfort, dnešné min/max, čas poslednej aktualizácie.
Každý widget má ikony (teplota, vlhkosť, miesto, čas, dátum, aktualizácia).

**3 widgety:** Kompakt (čas, adresa, teplota, vlhkosť, graf 24 h) · Detail (hodiny, adresa, dlaždice, veľký graf, min/max, rosný bod, komfort) · Všetky senzory (zoznam s adresou a minigrafom).

- Interval obnovy sa nastavuje na webe (Nastavenia → Android widgety) a aplikácia ho prevezme pri každej aktualizácii.
- **Štart po zapnutí telefónu**: `BOOT_COMPLETED` receiver hneď vykreslí posledné hodnoty, stiahne nové a naplánuje ďalšie obnovy.
  Ak po štarte ešte nebeží sieť, skúša to znova o minútu.
- Na telefónoch Xiaomi / Huawei / Oppo / Vivo v aplikácii povoľ **Automatické spustenie** a **Batéria bez obmedzení** (tlačidlá sú priamo v aplikácii).
- Android v režime šetrenia (Doze) môže obnovy zoskupiť – pri intervaloch pod ~10 minút je to normálne.
