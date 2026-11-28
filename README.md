# FEER – Integracja SZO i SMS (FeerCampaignBundle) dla Mautica 5/6

Dodaje do kreatora kampanii trzy akcje:

| Akcja | Klucz | Co robi |
|---|---|---|
| FEER: wygeneruj i wyślij zaświadczenie | `feer.campaign.generate_certificate` | `POST {SZO}/certificates/generate`, link do PDF zapisuje w wybranym polu kontaktu |
| FEER: utwórz zadanie dla koordynatora | `feer.campaign.create_coordinator_task` | `POST {SZO}/tasks/create`, numer zadania trafia do historii kontaktu |
| FEER: wyślij SMS przez własną bramkę | `feer.campaign.send_custom_sms` | SMS przez bramkę z ustawień (JSON albo SerwerSMS.pl), z pominięciem blokady SMS (DNC) |

Akcja kampanii tylko wrzuca komunikat do kolejki (Symfony Messenger, transport `feer_campaign`), więc `mautic:campaigns:trigger` nie czeka na SZO ani bramkę. Żądania HTTP wykonuje konsument kolejki (`messenger:consume feer_campaign`), z timeoutem 10 s i 3 ponowieniami przy błędach przejściowych (1, 3, 9 min). Każdy wynik (sukces, błąd, pominięcie) widać na osi czasu kontaktu.

## Struktura

```text
FeerCampaignBundle/
├── Assets/img/feer.svg
├── Config/config.php                 integracja (id mautic.integration.feercampaign)
├── Config/services.php               autowiring reszty klas
├── DependencyInjection/FeerCampaignExtension.php   ładuje services.php, dokłada transport Messengera
├── EventListener/CampaignSubscriber.php            rejestracja akcji + wrzucanie do kolejki
├── EventListener/TimelineSubscriber.php            wpisy na osi czasu kontaktu
├── Exception/ApiException.php, ConfigurationException.php
├── FeerCampaignBundle.php, FeerCampaignEvents.php
├── Form/Type/GenerateCertificateActionType.php, CreateCoordinatorTaskActionType.php, SendCustomSmsActionType.php
├── Integration/FeerCampaignIntegration.php         karta w Ustawienia → Wtyczki
├── Message/*Message.php                            DTO komunikatów
├── MessageHandler/*Handler.php                     wykonanie (#[AsMessageHandler])
├── Resources/views/FormTheme/sms_action.html.twig  licznik znaków SMS
├── Resources/views/Timeline/details.html.twig      szczegóły wpisu na osi czasu
├── Service/SzoApiClient.php                        klient SZO z podpisem HMAC-SHA256
├── Service/SmsGatewayClient.php, SmsText.php, ContactTokens.php, ContactHistory.php, IntegrationConfig.php
├── Tests/Unit/SmsTextTest.php
└── Translations/pl_PL/messages.ini, en_US/messages.ini
```

## Instalacja

W katalogu głównym Mautica (na marketing.feer.org.pl: `~/domains/marketing.feer.org.pl/public_html`):

```bash
cd plugins && git clone https://github.com/ziemowit-gil/mautic-feer-campaign.git FeerCampaignBundle && cd ..
php bin/console cache:clear
php bin/console mautic:plugins:reload
php bin/console messenger:setup-transports feer_campaign
```

Nazwa katalogu musi brzmieć dokładnie `FeerCampaignBundle`. Pliki 644, katalogi 755. Na MyDevil zamiast `php bin/console` użyj `~/mautic/bin/console`.

Potem w panelu: **Ustawienia → Wtyczki → „FEER – Integracja SZO i SMS”**:

1. Zakładka „Włączona/wyłączona”: włącz.
2. Zakładka „Klucze” (wszystko zapisuje się zaszyfrowane, **żadne pole nie jest wymagane** — SMS i SZO konfigurujesz niezależnie):
   - **Format żądania bramki SMS** — domyślnie „SerwerSMS.pl (API v2)”, albo „Własna bramka (JSON)”,
   - **Token bramki SMS** — dla SerwerSMS.pl: Panel Klienta → Ustawienia interfejsów → HTTPS API → Tokeny API,
   - **Domyślny nadawca** — do 11 znaków, zatwierdzony w panelu SerwerSMS; puste = SMS ECO z losowego numeru,
   - **Tryb testowy SerwerSMS** — Tak = SerwerSMS sprawdza żądanie, ale nic nie wysyła i nie pobiera opłat (na start zostaw Tak),
   - **Adres bramki SMS** — przy SerwerSMS.pl zostaw puste (domyślnie `https://api2.serwersms.pl/messages/send_sms.json`); przy własnej bramce pełny adres https://,
   - **Adres bazowy API SZO**, np. `https://szo.feer.org.pl/api/mautic`, i **Sekret HMAC** (ten sam, który zna SZO) — potrzebne tylko do akcji zaświadczeń i zadań.

Akcja SMS bez ustawień SZO działa; akcje SZO bez adresu i sekretu nie pojawią się w kreatorze (albo zgłoszą brak ustawień w historii kontaktu).

SerwerSMS a polskie znaki: z nadawcą wiadomość z polskimi znakami idzie jako SMS FULL z `utf=true` (70 znaków na część); bez nadawcy (SMS ECO) wtyczka sama zamienia ą→a, ł→l itd., bo ECO polskich znaków nie obsługuje.

Akcje pojawiają się w kreatorze kampanii dopiero przy włączonej integracji.

## Konsument kolejki (obowiązkowy)

Bez konsumenta komunikaty czekają w kolejce i nic się nie wysyła.

**Cron** (np. MyDevil — bez supervisora), co 5 minut, maks. 4 minuty pracy, blokada przed nakładaniem się:

```cron
*/5 * * * * /usr/bin/lockf -t 0 $HOME/mautic/logs/feer-campaign.lock $HOME/mautic/bin/console messenger:consume feer_campaign --time-limit=240 --memory-limit=256M --limit=500 >> $HOME/mautic/logs/feer-campaign.log 2>&1
```

Na Linuksie zamiast `lockf -t 0` użyj `flock -n`.

**Supervisor** (serwer z własnym procesem):

```ini
[program:mautic-feer-campaign]
command=php /var/www/mautic/bin/console messenger:consume feer_campaign --time-limit=3600 --memory-limit=256M
user=www-data
autorestart=true
stopwaitsecs=30
```

Kolejka domyślnie siedzi w bazie Mautica (`doctrine://default?queue_name=feer_campaign`, tabela `messenger_messages`). Inny transport: zmienna środowiskowa `MAUTIC_MESSENGER_DSN_FEER_CAMPAIGN`. Komunikaty, które wyczerpały ponowienia, trafiają do transportu `failed` Mautica (jeśli jest ustawiony): `messenger:failed:show`, `messenger:failed:retry`.

## Kontrakt API po stronie SZO

Wszystkie żądania: `POST`, `Content-Type: application/json; charset=utf-8`, nagłówki:

- `X-Mautic-Signature: <hex>` = `hash_hmac('sha256', <surowa treść żądania>, <sekret>)` — SZO liczy HMAC z dokładnie otrzymanych bajtów i porównuje przez `hash_equals`,
- `Idempotency-Key: <sha256>` — przy ponowieniu z kolejki przychodzi ten sam klucz; SZO powinno zwrócić poprzedni wynik zamiast tworzyć drugi raz.

Kody: 2xx = OK, 429 i 5xx = błąd przejściowy (Mautic ponowi), inne 4xx = błąd ostateczny (`{"message": "…"}` trafia do historii kontaktu).

**`/certificates/generate`** — żądanie:
```json
{"idempotency_key": "…", "lead": {"id": 1, "email": "…", "firstname": "…", "lastname": "…"}, "template_code": "CERT_WCAG_2026", "training_title": "…"}
```
odpowiedź: `{"status": "ok", "download_url": "https://…"}`. Klucz idempotencji = `sha256(leadId:campaignId:eventId)`.

**`/tasks/create`** — żądanie:
```json
{"idempotency_key": "…", "lead": {"id": 1, "email": "…", "firstname": "…", "lastname": "…", "phone": "…", "mobile": "…"}, "task_type": "phone_call|doc_verification|attendance_confirm", "priority": "normal|urgent", "assignee_email": null, "note": "…"}
```
odpowiedź: `{"task_id": "…"}`.

Uwaga: podpis nie zawiera znacznika czasu, więc nie chroni przed powtórzeniem przechwyconego żądania. Wystarcza przy HTTPS i idempotencji po stronie SZO.

## Bramka SMS — format „JSON”

`POST {sms_gateway_url}`, `Authorization: Bearer {token}`, `Idempotency-Key`, treść `{"to": "+48500600700", "from": "FEER", "message": "…"}`. Odpowiedź 2xx = wysłane (opcjonalnie `{"id": "…"}`).

## SMS — zasady

- Blokada (Do Not Contact) w kanale `sms` → pominięcie z wpisem w historii. Mautic nie ma „globalnej” blokady, tylko per kanał.
- Numer: `mobile`, a gdy pusty — `phone`; normalizacja do E.164 (9 cyfr → `+48…`, `48…` → `+48…`, `00…` → `+…`).
- Polskie znaki: z transliteracją 1 SMS = 160 znaków, bez niej 70. Licznik w formularzu akcji pokazuje długość i liczbę części.

## Aktualizacja i odinstalowanie

```bash
cd plugins/FeerCampaignBundle && git pull && cd ../.. && php bin/console cache:clear
```

Usunięcie: wyłącz integrację, usuń akcje z kampanii, zatrzymaj konsumenta, skasuj katalog, `cache:clear` i `mautic:plugins:reload`. Wpisy w historii kontaktów zostają.
