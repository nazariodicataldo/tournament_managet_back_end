<?php

// CLIENT HTTP REQUEST -> fetch
// BACKEND -> handles request (builds and sends response)
// CLIENT HTTP handles response -> does something

/* Routes per gestione squadre */

use App\Models\Player;
use App\Utils\Response;
use App\Models\Team;
use App\Models\TeamTournament;
use App\Models\Tournament;
use App\Utils\Request;
use Pecee\SimpleRouter\SimpleRouter as Router;

/**
 * GET /api/teams - Lista squadre
 */
Router::get('/teams', function () {
    try {
        $teams = Team::all();

        //Mi prendo tutti i giocatori collegati alla squadra
        $result = []; //array di appoggio
        foreach($teams as $team) {
            $team_array = $team->toArray(); //converto l'oggetto in array associativo
            $players = $team->players(); //mi prendo i giocatori collegati alla squadra

            //Sort dei giocatori per id
            usort($players, fn($a, $b) => $a->id <=> $b->id);

            $team_array['players'] = $players; 

            $result[] = $team_array; //salvo il nuovo array di squadre nell'array di appoggio
        }
        
        //Ordino gli array per ordine alfabetico
        usort($result, fn($a, $b) => $a['name'] <=> $b['name']);
        Response::success($result)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista squadre: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/teams/{id} - Lista squadra per id
 */
Router::get('/teams/{id}', function ($id) {
    try {
        $team = Team::find($id);

        if($team === null) {
            Response::error('Squadra non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $team_array = $team->toArray(); //converto l'oggetto in array associativo

        $players = $team->players(); //mi prendo i giocatori collegati alla squadra

        $team_array['players'] = $players; //aggiungo i giocatori all'array della squadra

        Response::success($team_array)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista squadre: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/teams - Crea nuovo squadra
 */
Router::post('/teams', function () {
    try {
        $request = new Request();
        $data = $request->json();

        // Validazione
        $errors = Team::validate($data);
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $team = Team::create($data);

        Response::success($team, Response::HTTP_CREATED, "Squadra creata con successo")->send();
    } catch (\Exception $e) {
        Response::error('Errore durante la creazione della nuova squadra: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/teams/generate - Seeding delle squadre
 */
Router::post('/teams/generate', function () {
    try {
        $request = new Request();
        $data = $request->json();

        //Numero di squadre da creare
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
        $filename = "./seeding/teams.json";

        //Verifico se il file esiste
        if (!file_exists($filename)) {
            Response::error('File Json non trovato', Response::HTTP_BAD_REQUEST)->send();
            return;
        }

        //Contenuto del file
        $content = file_get_contents($filename);

        //Converto il file Json in array associativo
        $content = json_decode($content, true) ?? [];

        $teams = [];

        //Ad ogni giro crea un nuova squadra
        for($i = 0; $i < $count; $i++) {
            //Se sfora l'array di squadre, esci dal ciclo
            if($i >= count($content)) {
                break;
            }

            // Validazione
            $errors = Team::validate($content[$i]);
            
            if (!empty($errors)) {
                Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
                return;
            }

            print_r($content[$i]);

            //Crea la squadra
            $team = Team::create($content[$i]);

            //Salvo con l'array di tutte le squadre
            $teams[] = $team;
        }

        Response::success($teams, Response::HTTP_CREATED, "Squadre create con successo")->send();
    } catch (\Exception $e) {
        Response::error('Errore durante la creazione della nuova squadra: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * PUT-PATCH /api/teams/{id} - Modifica squadra
 */
Router::match(['put', 'patch'], '/teams/{id}', function($id) {
    try {
        $request = new Request();
        $data = $request->json();

        $team = Team::find($id);
        if($team === null) {
            Response::error('Squadra non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $errors = Team::validate(array_merge($team->toArray(), $data));
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $team->update($data);

        Response::success($team, Response::HTTP_OK, "Squadra aggiornata con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'aggiornamento della squadra: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * DELETE /api/teams/{id} - Elimina squadra
 */
Router::delete('/teams/{id}', function($id) {
    try {
        $team = Team::find($id);
        if($team === null) {
            Response::error('Squadra non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        //Verifico se la squadra ha già partecipato o sta partecipando a tornei 

        //Mi prendo i team_tournaments, filtrando per l'id del torneo
        $team_tournaments = TeamTournament::where('team_id', '=', $id);

        $has_started = false; //flag se la squadra ha partecipato ad un torneo che non è draft e quindi è già iniziata
        foreach($team_tournaments as $t) {
            $tournament_id = $t->tournament_id;
            $tournament = Tournament::find((int)$tournament_id); //Mi prendo il torneo tramite id, ricavato dai tornei a cui ha partecipato la squadra da eliminare
            if($tournament->status !== 'draft') {
                $has_started = true; //appena trova una partecipazione ad un torneo che è già iniziato, imposta il flag a true ed esce dal ciclo
                break;
            }

        }
        
        //Se la squadra non ha partecipato a nessun torneo o questi non sono ancora iniziati, può essere eliminata
        if(!$has_started) {
            $team->delete();
        } else {
            Response::error('Impossibile eliminare la squadra. Ha già partecipato a tornei passati.', Response::HTTP_BAD_REQUEST)->send();
            return;
        }

        Response::success(null, Response::HTTP_OK, "Squadra eliminata con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'eliminazione della squadra: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});