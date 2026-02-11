<?php

// CLIENT HTTP REQUEST -> fetch
// BACKEND -> handles request (builds and sends response)
// CLIENT HTTP handles response -> does something

/* Routes per gestione tornei */

use App\Database\DB;
use App\Models\Game;
use App\Models\Team;
use App\Models\TeamTournament;
use App\Utils\Response;
use App\Models\Tournament;
use App\Utils\Request;
use Pecee\SimpleRouter\SimpleRouter as Router;

/**
 * GET /api/tournaments - Lista tornei
 */
Router::get('/tournaments', function () {
    try {
        $request = new Request();
        $status = $request->getParam('status');

        if ($status !== null) {

            $tournaments = Tournament::where('status', '=', $status);

            $result = [];
            foreach($tournaments as $tournament) {
                $winner = DB::select("SELECT winner_id FROM " . Game::getTableName() . " WHERE tournament_id = :tournament_id AND round = 'finale' ", [
                    "tournament_id" => (int)$tournament->id
                ]);

                $winner = array_values($winner)[0]['winner_id']; //mi prendo l'id della squadra vincitrice

                if($winner === null) {
                    Response::error("Vincitore non ancora decretato", Response::HTTP_NOT_FOUND)->send();
                } 

                $team = Team::find($winner);

                if($team === null) {
                    Response::error("Squadra non trovata", Response::HTTP_NOT_FOUND)->send();
                } 

                $tournament_array = $tournament->toArray();

                $tournament_array['winner'] = $team;

                $result[] = $tournament_array;
            }

            //Ordino gli array per Id
            usort($result, fn($a, $b) => $a['id'] <=> $b['id']);

        } else {
            $result = Tournament::all();

            //Ordino gli array per Id
            usort($result, fn($a, $b) => $a->id <=> $b->id);
        }

        Response::success($result)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista tornei: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/tournaments/{id} - Lista torneo per id
 */
Router::get('/tournaments/{id}', function ($id) {
    try {
        $tournament = Tournament::find($id);

        if($tournament === null) {
            Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        Response::success($tournament)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista tornei: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/tournaments/{id}/games - Lista partite di un torneo per id
 */
Router::get('/tournaments/{id}/games', function ($id) {
    try {
        $tournament = Tournament::find($id);

        if($tournament === null) {
            Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        $games = $tournament->games(); //mi prendo i giocatori collegati alla squadra

        $result = [];
        foreach($games as $game) {
            $game_array = $game->toArray();
            $game_array['team_a'] = $game->teamA();
            $game_array['team_b'] = $game->teamB();
            $game_array['winner'] = $game->winner();

            $result[] = $game_array;
        }

        usort($result, fn($a, $b) => $a['id'] <=> $b['id']); //sorting dell'array per id
        Response::success($result)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista tornei: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/tournaments/{id}/rounds - Lista di tutti i rounds di un torneo
 */
Router::get('/tournaments/{id}/rounds', function ($id) {
    try {
        $tournament = Tournament::find($id);

        if($tournament === null) {
            Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        $rounds = DB::select("SELECT round FROM " . Game::getTableName() . " WHERE tournament_id = :tournament_id GROUP BY round ORDER BY count(round) DESC", [
            "tournament_id" => (int)$id
        ]);
        Response::success($rounds)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista tornei: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/tournaments/{id}/dashboard - Ritorna tutte le statistiche sul torneo
 * - squadra vincitrice (se esiste)
 * - goal totali 
 * - partite giocate
 * - ultima partita giocata
 */
Router::get('/tournaments/{id}/dashboard', function ($id) {
    try {
        $tournament = Tournament::find($id);

        if($tournament === null) {
            Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        /* Array risultante */
        $result = []; 

        /* Mi prendo il vincitore */
        $winner = DB::select("SELECT winner_id FROM " . Game::getTableName() . " WHERE tournament_id = :tournament_id AND round = 'finale' ", [
            "tournament_id" => (int)$id
        ]);

        $winner = array_values($winner)[0]['winner_id']; //mi prendo l'id della squadra vincitrice

        /* if($winner === null) {
            Response::error("Vincitore non ancora decretato", Response::HTTP_NOT_FOUND)->send();
        }  */

        $team = $winner ? Team::find($winner) : null;

        /* if($team === null) {
            Response::error("Squadra non trovata", Response::HTTP_NOT_FOUND)->send();
        }  */

        $result['winner'] = $team; //Imposto all'array il team vincente

        /* Mi prendo il numero di goal segnati */
        $goals = DB::select("SELECT SUM(goal_a) + SUM(goal_b) AS total_goals FROM " . Game::getTableName() . " WHERE tournament_id = :tournament_id", [
            "tournament_id" => $tournament->id
        ]);

        $goals = array_values($goals)[0]['total_goals'];

        $result['total_goals'] = $goals;

        /* Mi prendo il numero di partite giocate */
        $played_match = DB::select("SELECT COUNT(winner_id) FROM " . Game::getTableName() . " WHERE tournament_id = :tournament_id", [
            "tournament_id" => $tournament->id
        ]);

        $played_match = array_values($played_match)[0]['count'];

        $result['count'] = $played_match;

        /* Mi prendo l'ultimo match giocato */
        $last_game = DB::select("SELECT * FROM games WHERE tournament_id = :tournament_id AND winner_id IS NOT NULL ORDER BY updated_at DESC limit 1", [
            "tournament_id" => $tournament->id
        ]);

        //Se c'è almeno un match giocato, me lo salvo nell'array
        if(!empty($last_game)) {
            $last_game = array_values($last_game)[0];
            $last_game['team_a'] = Team::find($last_game['team_a_id']);
            $last_game['team_b'] = Team::find($last_game['team_b_id']);
    
            $result['last_game'] = $last_game;
        } else {
            //altrimenti ritorno null, se non c'è ancora una partita giocata
            $result['last_game'] = null;
        }

        Response::success($result)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista tornei: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/tournaments - Crea nuovo torneo
 */
Router::post('/tournaments', function () {
    try {
        $request = new Request();
        $data = $request->json();

        // Validazione
        $errors = Tournament::validate($data);
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        //Modifico lo status in lowercase per avere maggiore coerenza
        if(isset($data['status'])) $data['status'] = strtolower(trim($data['status']));

        //Se non è impostata, imposto lo status draft
        if(!isset($data['status'])) {
            $data['status'] = Tournament::STATUS_DRAFT;
        }

        $tournament = Tournament::create($data);

        //Andiamo a creare le partite dinamicamente
        createBrackets($tournament->participants_number, $tournament);

        Response::success($tournament, Response::HTTP_CREATED, "Torneo creata con successo")->send();
    } catch (\Exception $e) {
        Response::error('Errore durante la creazione del nuovo torneo: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * PUT-PATCH /api/tournaments/{id} - Modifica torneo
 */
Router::match(['put', 'patch'], '/tournaments/{id}', function($id) {
    try {
        $request = new Request();
        $data = $request->json();

        $tournament = Tournament::find($id);
        if($tournament === null) {
            Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        $errors = Tournament::validate(array_merge($tournament->toArray(), $data));
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }
 
        //Se l'utente volesse cambiare il numero di partecipanti, prima mi assicuro che il torneo sia nello status draft
        //Poi rimuovo tutti i record con lo stesso tournament_id e poi rigenero le partite, chiamando la funzione

        $number = $tournament->participants_number; //Mi salvo il valore della proprietà in una variabile
        
        //prima verifico se il numero di partecipanti è diverso da quello salvato nel db
        if(isset($data['participants_number']) && $data['participants_number'] !== $number) { 
            updateParticipantsNumber((int)$data['participants_number'], $tournament);
        }

        //Se cambia lo stato in ready, genera le squadre sulle partite
        if(isset($data['status']) && $data['status'] === Tournament::STATUS_READY) {
            generateFirstRound($tournament);
        }


        $tournament->update($data);

        Response::success($tournament, Response::HTTP_OK, "Torneo aggiornato con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'aggiornamento del torneo: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * DELETE /api/tournaments/{id} - Elimina torneo
 */
Router::delete('/tournaments/{id}', function($id) {
    try {
        $tournament = Tournament::find($id);
        if($tournament === null) {
            Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        $tournament->delete();

        Response::success(null, Response::HTTP_OK, "Torneo eliminato con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'eliminazione del torneo: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

//Funzione che prende tutte le foglie del mio albero di partite
//Ovvero tutte le partite che non sono puntate da nessun next_game_id
//Mi serve per generare l'accopiamento per il primo round
function selectLeafs(int $tournament_id):array {
    //Mi prendo le foglie dell'albero, ovvero tutti i match che non indirizzati da next_game_id
    $games = DB::select("SELECT * 
        FROM " . Game::getTableName() . " g 
        WHERE g.tournament_id = :tournament_id
        AND g.id NOT IN (
                SELECT next_game_id
                FROM " . Game::getTableName() . " g2
                WHERE g2.tournament_id = :tournament_id
                AND g2.next_game_id IS NOT NULL
            );", [
            "tournament_id" => $tournament_id
        ]);

    $games = array_map(fn($game) => new Game($game), $games); //Trasformo da array associativo ad array di oggetti
    return $games;
}

//Funzione che genera gli accoppiamenti per il primo round
//Viene invocata non appena lo status del torneo diventa ready
function generateFirstRound(Tournament $tournament):void {
    //Verifico che il numero di partecipanti sia stato rispettato
    $tournaments = TeamTournament::where('tournament_id', '=', (int)$tournament->id);

    if(count($tournaments) !== $tournament->participants_number) {
        Response::error("Numero di partecipanti inferiori a quello richiesto: $tournament->participants_number", Response::HTTP_BAD_REQUEST)->send();
        return;
    }

    //Mi prendo i team_tournaments, filtrando per l'id del torneo
    $team_tournaments = TeamTournament::where('tournament_id', '=', $tournament->id);

    //Mi prendo tutte le squadre collegate al torneo
    $teams = [];
    foreach($team_tournaments as $partecipation) {
        $teams[] = $partecipation->team_id;
    }

    //Trasformo l'array casuale
    shuffle($teams);

    $games = selectLeafs($tournament->id);

    //Per ogni partita, assegno le due squadre
    foreach($games as $game) { 
        $game_data = $game->toArray();
        $game_data['team_a_id'] = (int)array_shift($teams); //Prendi il primo elemento dell'array
        $game_data['team_b_id'] = (int)array_pop($teams); //Prendi l'ultimo elemento dell'array
        $game_data['status'] = Game::STATUS_READY; //cambio lo status, da waiting a ready

        //Faccio l'update per ogni partita
        $game->update($game_data);
    }
}

//Funzione che genera automaticamente le date delle partite
function setMatchStart(string $round, int $tournament_year): string {

    //Mi prendo la data di oggi
    $datetime = new DateTime();
    //Imposto l'orario delle partite a 20:45
    $datetime->modify("20:45");
    //Mi trovo la differenza di anni: anno del torneo - anno attuale
    $new_year = $tournament_year - (int)$datetime->format('Y');
    switch($round) {
        case Game::FINAL : 
            $datetime->modify("+7 days");
            $datetime->modify("+$new_year years");
            return $datetime->format('d-m-Y H:i');

        case Game::SEMIFINAL :
            $datetime->modify("+4 days");
            $datetime->modify("+$new_year years");
            return $datetime->format('d-m-Y H:i');

        case Game::QUARTER_FINALS :
            $datetime->modify("+2 days");
            $datetime->modify("+$new_year years");
            return $datetime->format('d-m-Y H:i');

        default :
            $datetime->modify("+$new_year years");
            return $datetime->format('d-m-Y H:i');
    }    
}

//Funzione che gestisce l'aggiornamento dei numeri dei partecipanti di un torneo
//Come primo parametro accetta il nuovo valore da andare ad aggiornare
//Come secondo, l'oggetto torneo
function updateParticipantsNumber(int $data_participants, Tournament $tournament):void {

    //Poi verifico se lo status del torneo è draft
    //se è diverso, manda errore
    if($tournament->status !== 'draft') {
        Response::error('Non puoi modificare il numero di partecipanti in un torneo in corso.', Response::HTTP_BAD_REQUEST)->send();
        return;
    }

    //Cancello tutti i record con lo stesso tournament_id
    DB::delete("DELETE FROM " . Game::getTableName() . " WHERE tournament_id = :tournament_id", [
        "tournament_id" => $tournament->id
    ]);

    //Ricreo le partite
    createBrackets($data_participants, $tournament);
}


//Funzione per creare dinamicamente le partite
function createBrackets(int $number, Tournament $tournament):void {

        if($number >= 2) { //Se ci sono almeno 2 partecipanti, mi crei la finale
            $final = Game::create([
                "tournament_id" => $tournament->id,
                "status" => Game::STATUS_WAITING,
                "round" => Game::FINAL,
                "start" => setMatchStart(Game::FINAL, $tournament->year),
            ]);
        }

        $semifinals = [];
        if($number >= 4) { //Se ci sono almeno 4 partecipanti, mi crei anche le semifinali e gli passo l'id della finale come next_game_id
            for($i = 0; $i < 2; $i++) {
                $semifinals[] = Game::create([
                    "tournament_id" => $tournament->id,
                    "round" => Game::SEMIFINAL,
                    "status" => Game::STATUS_WAITING,
                    "next_game_id" => $final->id,
                    "start" => setMatchStart(Game::SEMIFINAL, $tournament->year),
                ]);
            }
        }

        $quarter = [];
        if($number >= 8) { // se ci sono almeno 8 partecipanti, mi creo i quarti e per ogni quarti di finale associo, come next_game_id, l'id di una semifinale
            $cont = 0;
            for($i = 0; $i < 4; $i++) {
                if($i !== 0 && $i % 2 === 0) $cont++;

                $quarter[] = Game::create([
                    "tournament_id" => $tournament->id,
                    "round" => Game::QUARTER_FINALS,
                    "status" => Game::STATUS_WAITING,
                    "next_game_id" => $semifinals[$cont]->id,
                    "start" => setMatchStart(Game::QUARTER_FINALS, $tournament->year),
                ]);
            }
        }

        if($number >= 16) { //se ci sono almeno 16 squadre, mi creo gli ottavi e per ogni 2 associo l'id di un quarto
            $cont = 0;
            for($i = 0; $i < 8; $i++) {
                if($i !== 0 && $i % 2 === 0) $cont++;

                Game::create([
                    "tournament_id" => $tournament->id,
                    "round" => Game::ROUND_16,
                    "status" => Game::STATUS_WAITING,
                    "next_game_id" => $quarter[$cont]->id,
                    "start" => setMatchStart(Game::ROUND_16, $tournament->year),
                ]);
            }
        }
}