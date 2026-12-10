# Projekt-3-rok-I-semestr - backend

Repozytorium projektowe odpowiadające za backend.

Zespół:
| Imie       | Role                      |
| ---------- | ------------------------- |
| Paweł.D    | backend / devops          |
| Tobiasz.J  | PM / Tester               |
| Kacper.B   | Frontend / PM / Tester    |
| Grzegorz.S | Backend / devops / Tester |

Opis projektu:

# Platforma zgłaszania i obsługi usterek infrastruktury miejskiej

**Opis aplikacji**

Aplikacja webowa umożliwiająca mieszkańcom zgłaszanie problemów z infrastrukturą miejską (uszkodzone latarnie, dziury w drogach, zniszczone znaki i ławki, nielegalne śmieci) oraz śledzenie postępu ich naprawy. Zgłoszenia trafiają do pracowników urzędu, którzy zarządzają ich realizacją, a cały proces jest jawny dla mieszkańców.

**Główne funkcje**

- **Konta użytkowników:** rejestracja klasyczna (e-mail i hasło) oraz przez zewnętrznego dostawcę OAuth (np. Google).
- **Mapa zgłoszeń:** interaktywna mapa z wszystkimi zgłoszonymi problemami, widoczna dla użytkowników.
- **Nowe zgłoszenie:** wskazanie miejsca na mapie lub użycie geolokalizacji, wybór kategorii, opis i zdjęcia.
- **Wykrywanie duplikatów:** przed dodaniem zgłoszenia system wyszukuje podobne zgłoszenia w pobliżu (z uwzględnieniem odległości geograficznej i kategorii). Użytkownik może wybrać „ten problem również mnie dotyczy” zamiast tworzyć duplikat.
- **Obserwowanie zgłoszeń:** użytkownicy obserwują wybrane zgłoszenia i dostają powiadomienia o zmianie ich statusu.
- **Obsługa przez urząd:** pracownik zmienia status (zgłoszone → przyjęte → przekazane do realizacji → w realizacji → rozwiązane / odrzucone), dodaje publiczne komentarze i zdjęcie po naprawie.
- **Statystyki publiczne:** liczba zgłoszeń według kategorii, średni czas realizacji, liczba rozwiązanych zgłoszeń.
- **Panel administratora:** mapa obszarów z największą liczbą zgłoszeń (heatmapa), zarządzanie użytkownikami i kategoriami, podgląd logów aplikacji.

**Role w systemie**

| Rola | Uprawnienia |
|---|---|
| Użytkownik | zgłaszanie, obserwowanie, potwierdzanie problemów, przeglądanie mapy i statystyk |
| Pracownik urzędu | zmiana statusów, komentarze, zdjęcia po naprawie |
| Administrator | wszystko powyżej oraz zarządzanie użytkownikami, kategoriami, logami i mapą koncentracji zgłoszeń |

# Backend

REST API projektu zbudowane w Laravel, uruchamiane w kontenerach Docker:

| Serwis | Rola |
|---|---|
| `app` | PHP-FPM z aplikacją Laravel |
| `nginx` | serwer HTTP (port `APP_PORT`) |
| `mysql` | baza MySQL 8.4 (`backend` + testowa `backend_testing`) |
| `queue` | worker kolejki (`php artisan queue:work`, kolejka `database`) |
| `mailpit` | lokalna skrzynka SMTP do podglądu wysyłanych maili (panel na porcie `FORWARD_MAILPIT_DASHBOARD_PORT`) |

## Wymagania
- Git
- Docker z Docker Compose
- Windows: WSL 2, repozytorium sklonowane do systemu plików WSL

## Pierwsze uruchomienie
```bash
git clone git@github.com:januszex-ai/Projekt-3-rok-I-semestr---backend.git backend
cd backend
cp .env.example .env          # ustaw UID i GID na wyniki: id -u / id -g
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app php artisan storage:link   # publiczny dostęp do zdjęć z dysku `public`
docker compose restart queue                       # worker startuje dopiero po composer install i key:generate
```
Aplikacja: http://localhost:8000 · Health check: http://localhost:8000/api/v1/health · Mailpit: http://localhost:8025

### Maile i kolejka
- Wszystkie maile wysyłane lokalnie trafiają do Mailpit (http://localhost:8025) – nic nie wychodzi na zewnątrz.
- Zadania w tle (maile, powiadomienia) obsługuje serwis `queue`. Worker trzyma kod w pamięci, więc **po zmianach w kodzie** uruchom `docker compose restart queue`.
- Logi workera: `docker compose logs -f queue`.
- Test wysyłki maila:
  ```bash
  docker compose exec app php artisan tinker --execute="Mail::raw('Test MENEL', fn (\$m) => \$m->to('test@example.com')->subject('Test'));"
  ```
  Wiadomość „Test” powinna pojawić się w Mailpit.

## Dokumentacja API (OpenAPI)
Dokumentację generuje [Scramble](https://scramble.dedoc.co) bezpośrednio z kodu (trasy, FormRequesty, API Resources, typy zwracane) – nie piszemy ręcznie pliku YAML.

| Adres | Zawartość |
|---|---|
| http://localhost:8000/docs/api | interaktywny podgląd (UI) |
| http://localhost:8000/docs/api.json | specyfikacja OpenAPI 3.1 (JSON) |

Dokumentacja jest dostępna tylko przy `APP_ENV=local` lub `staging` (gate `viewApiDocs` w `AppServiceProvider`); w innych środowiskach zwraca 403.

Eksport specyfikacji do pliku `openapi.json` w katalogu projektu (np. dla frontendu lub generatora klienta):
```bash
docker compose exec app php artisan scramble:export --path=openapi.json
```
Uwierzytelnianie Sanctum (ciasteczko sesji + nagłówek `X-XSRF-TOKEN`) jest opisane w specyfikacji jako schemat `sanctumCookie` – konfiguracja w `config/scramble.php` (`security_strategy`) i `app/OpenApi/SanctumCookieSecurityStrategy.php`.

## Uwierzytelnianie (Sanctum SPA)

API używa sesji w ciasteczku (Laravel Sanctum, tryb SPA), bez tokenów Bearer. Frontend musi działać z domeny z listy `SANCTUM_STATEFUL_DOMAINS` (domyślnie m.in. host z `FRONTEND_URL`) i wysyłać żądania z `credentials: 'include'` (axios: `withCredentials: true`, `withXSRFToken: true`).

1. `GET /sanctum/csrf-cookie` ustawia ciasteczko `XSRF-TOKEN`.
2. `POST /api/v1/auth/login` (`email`, `password`, opcjonalnie `remember`) albo `POST /api/v1/auth/register`, z nagłówkiem `X-XSRF-TOKEN` (wartość ciasteczka).
3. `GET /api/v1/auth/me` zwraca zalogowanego użytkownika, `POST /api/v1/auth/logout` kończy sesję.

Logowanie ma limit 5 prób na minutę (dla pary e-mail + IP). Żądanie spoza domen frontendu (bez nagłówka `Origin`/`Referer`) dostaje 400.

### Logowanie przez Google

1. W Google Cloud Console utwórz klienta OAuth typu „Web application” i dodaj „Authorized redirect URI” równy `GOOGLE_REDIRECT_URI` (lokalnie `http://localhost:8000/api/v1/auth/google/callback`).
2. Wpisz `GOOGLE_CLIENT_ID` i `GOOGLE_CLIENT_SECRET` do `.env`, potem `docker compose exec app php artisan config:clear`.
3. Frontend otwiera w przeglądarce (link lub `window.location`, nie axios) `GET /api/v1/auth/google/redirect`. Po zgodzie Google wraca na `/callback`, a backend przekierowuje na `{FRONTEND_URL}/auth/google/callback`:
   - `?status=success`: sesja ustawiona, frontend pobiera użytkownika z `GET /api/v1/auth/me`;
   - `?status=error&reason=...`: `cancelled`, `invalid_state`, `email_unverified`, `account_inactive` albo `failed`.

Konto szukane jest po `google_id`, potem po e-mailu potwierdzonym przez Google (konto zostaje powiązane, hasło działa dalej); w innym wypadku powstaje nowy mieszkaniec bez hasła.

### Reset hasła

1. `POST /api/v1/auth/forgot-password` (`email`) zawsze odpowiada 204 – także dla nieznanego lub zablokowanego konta, żeby nie dało się sprawdzić, kto ma konto. Jeśli konto istnieje i jest aktywne, kolejka wysyła mail z linkiem `{FRONTEND_URL}/reset-password?token=...&email=...` (lokalnie podgląd w Mailpit, http://localhost:8025; worker: `docker compose restart queue` po zmianach w kodzie).
2. Frontend pod `/reset-password` pokazuje formularz i wysyła `POST /api/v1/auth/reset-password` (`token`, `email`, `password`, `password_confirmation`) → 204. Link jest ważny 60 minut i działa raz; zły, wygasły lub użyty token → 422 na polu `token`.

Oba endpointy mają limit 5 żądań na minutę na IP; jeden mail na konto co 60 sekund.

## Dane demonstracyjne
`docker compose exec app php artisan db:seed --class=DemoSeeder` tworzy konta i dane do prezentacji (można uruchamiać wielokrotnie – nie dubluje danych i nie nadpisuje haseł):

| Rola | E-mail | Hasło |
|---|---|---|
| administrator | `SEED_ADMIN_EMAIL` (domyślnie `admin@menel.local`) | `SEED_ADMIN_PASSWORD` |
| `SEED_DEMO_PASSWORD` | wspólne hasło kont demo urzędników i mieszkańców (`DemoSeeder`, `menel:reset-demo`); poza `local`/`testing` wymagane, lokalnie domyślnie `password` | puste |
| urzędnik | `urzednik1@menel.local`, `urzednik2@menel.local` | `SEED_DEMO_PASSWORD` |
| mieszkaniec | `mieszkaniec1@menel.local` … `mieszkaniec3@menel.local` | `SEED_DEMO_PASSWORD` |

Lokalnie (`APP_ENV=local`) bez ustawionych haseł obowiązuje `password`. Poza `local`/`testing` hasła są wymagane i trzymamy je tylko w prywatnej notatce zespołu, nigdy w repozytorium.

Seeder dodaje 40 zgłoszeń w Legnicy z ostatnich ~2,5 miesiąca we wszystkich statusach (ze zdjęciami, komentarzami urzędu, głosami i spójną historią zmian statusu). Zgłoszenia przechodzą przez te same akcje co API, więc historia, audyt i `resolved_at` są zgodne z cyklem życia; zdjęcia to wygenerowane obrazki zastępcze.

Na stagingu dane demo przywraca `php artisan menel:reset-demo --force`: **usuwa wszystkie dane** (`migrate:fresh`) i zdjęcia zgłoszeń, potem uruchamia `DemoSeeder`. Bez `--force` komenda pyta o potwierdzenie.

## Zmienne środowiskowe
| Zmienna | Opis | Domyślnie |
|---|---|---|
| `APP_URL` | adres backendu | `http://localhost:8000` |
| `FRONTEND_URL` | adres frontendu dopuszczony przez CORS (z ciasteczkami) i domyślnie dodany do domen Sanctum | `http://localhost:5173` |
| `SANCTUM_STATEFUL_DOMAINS` | lista hostów (z portem, po przecinku), które dostają uwierzytelnianie ciasteczkiem Sanctum; puste = `localhost`, `127.0.0.1`, host z `APP_URL` i z `FRONTEND_URL` | puste |
| `GOOGLE_CLIENT_ID` | ID klienta OAuth Google (Google Cloud Console → Credentials) | puste |
| `GOOGLE_CLIENT_SECRET` | sekret klienta OAuth Google; tylko w `.env`, nigdy w repo | puste |
| `GOOGLE_REDIRECT_URI` | adres callbacku zarejestrowany w Google jako „Authorized redirect URI” | `${APP_URL}/api/v1/auth/google/callback` |
| `SEED_ADMIN_EMAIL` | e-mail testowego administratora tworzonego przez `AdminSeeder` | `admin@menel.local` |
| `SEED_ADMIN_PASSWORD` | hasło testowego administratora; poza `local`/`testing` wymagane (bez niego seeder pomija konto), lokalnie domyślnie `password` | puste |
| `APP_PORT` | port aplikacji na hoście | `8000` |
| `FORWARD_DB_PORT` | port MySQL na hoście | `3306` |
| `FORWARD_MAILPIT_DASHBOARD_PORT` | port panelu Mailpit na hoście | `8025` |
| `UID` / `GID` | identyfikatory użytkownika hosta (uprawnienia plików) | `1000` |
| `DB_*` | dane dostępowe bazy MySQL w kontenerze | patrz `.env.example` |
| `QUEUE_CONNECTION` | sterownik kolejki | `database` |
| `MAIL_MAILER` | sposób wysyłki maili | `smtp` |
| `MAIL_HOST` / `MAIL_PORT` | serwer SMTP (lokalnie Mailpit w sieci Compose) | `mailpit` / `1025` |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | nadawca maili | `no-reply@menel.local` / `APP_NAME` |
| `MUNICIPAL_ALERT_EMAIL` | skrzynka urzędu, która dostaje maila o każdym nowym zgłoszeniu; **tylko skrzynka testowa** (lokalnie wszystko łapie Mailpit); puste = brak powiadomień | `urzad@menel.local` (`.env.example`) |

## Przydatne polecenia
| Polecenie | Opis |
|---|---|
| `docker compose up -d` | start środowiska |
| `docker compose up -d --build` | przebudowa obrazu PHP po zmianie `docker/php/Dockerfile` (np. GD z JPEG/WebP do zdjęć zgłoszeń) |
| `docker compose down` | zatrzymanie środowiska |
| `docker compose exec app php artisan <polecenie>` | Artisan |
| `docker compose exec app composer <polecenie>` | Composer |
| `docker compose logs -f app` | logi aplikacji |
| `docker compose logs -f queue` | logi workera kolejki |
| `docker compose restart queue` | przeładowanie workera po zmianach w kodzie |
| `docker compose exec app php artisan db:seed --class=DemoSeeder` | konta i dane demonstracyjne (patrz „Dane demonstracyjne”) |
| `docker compose exec app php artisan menel:reset-demo` | **usunięcie wszystkich danych** i ponowne wgranie danych demo (staging) |
| `docker compose down -v` | zatrzymanie i **usunięcie danych bazy** |

## Jakość kodu
Przed wysłaniem zmian uruchom wszystkie sprawdzenia (te same co w CI):

```bash
docker compose exec app composer ci
```

| Polecenie | Opis |
|---|---|
| `composer lint` | sprawdzenie stylu kodu (Pint) |
| `composer lint:fix` | automatyczna poprawa stylu |
| `composer analyse` | analiza statyczna (Larastan) |
| `composer test` | testy (MySQL, baza `backend_testing`) |

Testy korzystają z osobnej bazy `backend_testing` na MySQL 8.4 (nie SQLite – funkcje przestrzenne `ST_*` nie istnieją w SQLite). Baza jest tworzona automatycznie przez skrypt `docker/mysql/init/01-create-testing-database.sh`, ale **tylko przy pierwszym starcie z pustym wolumenem**. Jeśli Twój wolumen MySQL powstał wcześniej (testy kończą się błędem `Access denied ... to database 'backend_testing'`), uruchom skrypt jednorazowo – bez kasowania danych:

```bash
docker compose exec mysql bash /docker-entrypoint-initdb.d/01-create-testing-database.sh
```

##Współpraca

Zasady pracy z repozytorium (proces pull requestów, nazewnictwo gałęzi, konwencja commitów, przegląd kodu) są wspólne dla wszystkich repozytoriów projektu i opisane w dokumencie [CONTRIBUTING.md](https://github.com/januszex-ai/.github/blob/main/CONTRIBUTING.md).

Zadania i postęp sprintów śledzimy na [tablicy projektu](https://github.com/orgs/januszex-ai/projects/1).

Stack Technologiczny:

Link do Figma:




