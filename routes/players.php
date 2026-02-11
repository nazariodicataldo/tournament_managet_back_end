<?php

// CLIENT HTTP REQUEST -> fetch
// BACKEND -> handles request (builds and sends response)
// CLIENT HTTP handles response -> does something

/* Routes per gestione giocatori */


use App\Utils\Response;
use App\Models\Player;
use App\Database\DB;
use App\Utils\Request;
use Pecee\SimpleRouter\SimpleRouter as Router;

/**
 * GET /api/players - Lista giocatori
 */
Router::get('/players', function () {
    try {
        $request = new Request();

        $name = $request->getParam('search');
        if($name !== null) {
            $players = Player::where("first_name", '=', $name);
        } else {
            $players = Player::all();
        }

        //Mi prendo la squadra collegato al giocatore
        $result = []; //array di appoggio
        foreach($players as $player) {
            $player_array = $player->toArray(); //converto l'oggetto in array associativo
            $team = $player->team(); //mi prendo la squadra collegata al giocatore
            $player_array['team'] = $team; 

            $result[] = $player_array; //salvo il nuovo array di squadre nell'array di appoggio
        }

        //Sorting per Id del giocatore
        usort($result, fn($a, $b) => $a['id'] <=> $b['id']);


        Response::success($result)->send();

    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista giocatori: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/players/free_agents - Lista giocatori liberi
 */
Router::get('/players/free_agents', function () {
    try {
        $players = DB::select("SELECT * FROM players WHERE team_id IS NULL");

        Response::success($players)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista giocatori liberi: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/players/{id} - Lista giocatore per id
 */
Router::get('/players/{id}', function ($id) {
    try {
        $player = Player::find($id);

        if($player === null) {
            Response::error('Giocatore non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        Response::success($player)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista giocatori: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/players - Crea nuovo giocatore
 */
Router::post('/players', function () {
    try {
        $request = new Request();
        $data = $request->json();

        //Se il team_id dovesse essere 0, imposto a null
        if(isset($data['team_id']) && $data['team_id'] === 0) {
            $data['team_id'] = null;
        } 

        // Validazione
        $errors = Player::validate($data);
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        //rendo il ruolo del giocatore in lowercase
        $data['role'] = strtolower(trim($data['role']));

        $player = Player::create($data);

        Response::success($player, Response::HTTP_CREATED, "Giocatore creato con successo")->send();
    } catch (\Exception $e) {
        Response::error('Errore durante la creazione del nuovo giocatore: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/players/generate - Seeding dei giocatori
 */
Router::post('/players/generate', function () {
    try {
        $request = new Request();
        $data = $request->json();

        //Numero di giocatori da creare
        $count = $data['count']; //recupero i dati dal body

        //Validazione count
        if($count !== '' && $count !== null) {
            if(!is_numeric($count)) {
                $errors['count'] = 'Il campo count deve essere un numero';
            } else if($count < 1) {
                $errors['count'] = 'Il campo count deve maggiore di 0';
            }
        } else {
            $errors['count'] = 'Il campo count è richiesto';
        }

        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        //Prendo i dati dal Json
        $filename = "./seeding/players.json";


        //Verifico se il file esiste
        if (!file_exists($filename)) {
            Response::error('File Json non trovato', Response::HTTP_BAD_REQUEST)->send();
            return;
        }

        //Contenuto del file
        $content = file_get_contents($filename);

        //Converto il file Json in array associativo
        $content = json_decode($content, true) ?? [];

        $players = [];

        //Ad ogni giro crea un nuova giocatore
        for($i = 0; $i < $count; $i++) {
            //Se sfora l'array di giocatori, esci dal ciclo
            if($i >= count($content)) {
                break;
            }

            // Validazione
            $errors = Player::validate($content[$i]);
            
            if (!empty($errors)) {
                Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
                return;
            }

            //Crea la giocatore
            $player = Player::create($content[$i]);

            //Salvo con l'array di tutte le giocatori
            $players[] = $player;
        }

        Response::success($players, Response::HTTP_CREATED, "Giocatore creato con successo")->send();
    } catch (\Exception $e) {
        Response::error('Errore durante la creazione del nuovo giocatore: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * PUT-PATCH /api/players/{id} - Modifica giocatore
 */
Router::match(['put', 'patch'], '/players/{id}', function($id) {
    try {
        $request = new Request();
        $data = $request->json();

        $player = Player::find($id);
        if($player === null) {
            Response::error('Giocatore non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        $errors = Player::validate(array_merge($player->toArray(), $data));
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $player->update($data);

        Response::success($player, Response::HTTP_OK, "Giocatore aggiornato con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'aggiornamento del giocatore: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * DELETE /api/players/{id} - Elimina giocatore
 */
Router::delete('/players/{id}', function($id) {
    try {
        $player = Player::find($id);
        if($player === null) {
            Response::error('Giocatore non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        $player->delete();

        Response::success(null, Response::HTTP_OK, "Giocatore eliminato con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'eliminazione del giocatore: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});