<?php

// CLIENT HTTP REQUEST -> fetch
// BACKEND -> handles request (builds and sends response)
// CLIENT HTTP handles response -> does something

/* Routes per gestione tornei */

use App\Database\DB;
use App\Models\Game;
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
        $tournaments = Tournament::all();
        Response::success($tournaments)->send();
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
        $data['status'] = strtolower(trim($data['status']));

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
function generateFirstRound(Tournament $tournament) {
    //Verifico che il numero di partecipanti sia stato rispettato
    $teams = TeamTournament::where('tournament_id', '=', (int)$tournament->id);

    if(count($teams) !== $tournament->participants_number) {
        Response::error("Numero di partecipanti inferiori a quello richiesto: $tournament->participants_number", Response::HTTP_BAD_REQUEST)->send();
        return;
    }

    //Mi prendo tutte le squadre collegate al torneo
    $teams = array_map(function($item) {
            return $item->team_id;
        }, $teams);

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
function updateParticipantsNumber(int $data_participants, Tournament $tournament) {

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