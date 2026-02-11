# Tournament Manager Back End

Back End della Web App Tournament Manger per gestire sia l'archiviazione di tornei di calcio, squadre e calciatori e sia la generazione automatica degli abbinamenti che l'avanzamento delle squadre vincitrici nel torneo. n

## Installazione

### Installare tutte le dipendenze PHP

```bash
composer composer install
```

### Setup iniziale

1. **Configura il web server** per puntare alla directory `public/` (se non è già configurato)

2. **Configura la connessione al database** in `config/database.example.php`

3. **Configura il CORS** in `config/cors.php`

4. **Configura le route** in `routes/index.php`

5. **Avvia server di sviluppo** php -S localhost:8000 -t public

## Struttura del Progetto

```
torneo_back_end/
├── config/
│   ├── database.php     # Configurazione database
│   └── cors.php         # Configurazione CORS
├── routes/
│   └── index.php        # Definizione route
│   └── games.php        # Ruote con funzionalità CRUD della partita e per gestire l'avanzamento automatico della squadra vincitrice nel torneo
│   └── player_teams.php # Ruote per gestire la lista di giocatori collegata ad una squadra
│   └── players.php      # Ruote con funzionalità CRUD dei giocatori
│   └── team_tournaments.php # Ruote con funzionalità CRUD della tabella pivot team_tournaments per risolvere la molti-a-molti tra teams e tournaments
│   └── teams.php        # Ruote con funzionalità CRUD delle squadre
│   └── tournaments.php  # Ruote con funzionalità CRUD dei tornei e per gestire la creazione automatica dei brackets
├── public/
│   └── index.php        # Entry point
│   ├── seeding/
│   ├── └── players.json              # Json con valori placeholder dei giocatori per il seeding
│   └── └── teams.json                # Json con valori placeholder delle squadre per il seeding
├── src/
│   ├── bootstrap.php    # Bootstrap dell'applicazione
│   ├── Database/
│   ├── ├── DB.php              # Classe DB
│   │   └── JSONDB.php          # Classe JSONDB
│   ├── Models/
│   │   └── BaseModel.php       # Classe BaseModel
│   │   └── Game.php            # Classe Game con validazione lato server
│   │   └── Player.php          # Classe Player con validazione lato server
│   │   └── Team.php            # Classe Team con validazione lato server
│   │   └── TeamTournament.php  # Classe TeamTournament con validazione lato server
│   │   └── Team.php            # Classe Team con validazione lato server
│   └── Utils/
│       ├── Request.php         # Classe Request
│       └── Response.php        # Gestione risposte JSON
├── composer.json        # Dipendenze Composer
└── README.md           # Questo file
```

## Tecnologie e librerie utilizzate
- PHP 8.x
- PostgreSQL 15.x
- PDO
- Pecee SimpleRouter 5.x
- Composer 2.x
- PHP built-in server
- Architettura (Routes → Services → Models)
- CORS custom configuration
