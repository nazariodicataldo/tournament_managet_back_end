<?php

// CLIENT HTTP REQUEST -> fetch
// BACKEND -> handles request (builds and sends response)
// CLIENT HTTP handles response -> does something

/* Routes per gestione partite */

use App\Models\Game;
use App\Models\Tournament;
use App\Utils\Response;
use App\Utils\Request;
use Pecee\SimpleRouter\SimpleRouter as Router;

/**
 * GET /api/games - Lista partite
 */
Router::get('/games', function () {
    try {
        //Verifico se games ha dei query params, per filtrare in base al torneo
        $request = new Request();
        $tournament_id = $request->getParam('tournament_id');

        if ($tournament_id !== null) {

            //Controllo se il torneo puntato esiste
            $tournament = Tournament::find((int)$tournament_id);

            if($tournament === null) {
                Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
            }

            $games = Game::where('tournament_id', '=', (int)$tournament_id);
        } else {
            $games = Game::all();
        }

        //Itero sull'array di giochi per aggiungerci la squadra
        $result = [];
        foreach($games as $game) {
            $game_array = $game->toArray();
            $game_array['team_a'] = $game->teamA();
            $game_array['team_b'] = $game->teamB();
            $game_array['winner'] = $game->winner();

            $result[] = $game_array;
        }

        Response::success($result)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista partite: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/games/{id} - Lista partita per id
 */
Router::get('/games/{id}', function ($id) {
    try {
        $game = Game::find($id);

        if($game === null) {
            Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $game_array = $game->toArray();
        $game_array['team_a'] = $game->teamA();
        $game_array['team_b'] = $game->teamB();
        $game_array['winner'] = $game->winner();

        Response::success($game_array)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista partite: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/games - Crea nuova partita
 */
Router::post('/games', function () {
    try {
        $request = new Request();
        $data = $request->json();

        // Validazione
        $errors = Game::validate($data);
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $game = Game::create($data);

        Response::success($game, Response::HTTP_CREATED, "Partita creata con successo")->send();
    } catch (\Exception $e) {
        Response::error('Errore durante la creazione del nuova partita: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * PUT-PATCH /api/games/{id} - Modifica partita
 */
Router::match(['put', 'patch'], '/games/{id}', function($id) {
    try {
        $request = new Request();
        $data = $request->json();

        $game = Game::find($id);
        if($game === null) {
            Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $errors = Game::validate(array_merge($game->toArray(), $data));
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        //Posso modificare le partite solo se il torneo è iniziato ma non è ancora concluso
        $tournament = Tournament::find($game->tournament_id); //Prima mi prendo il torneo
        
        if($tournament === null) { //Verifico che esista
            Response::error('Torneo non trovato', Response::HTTP_NOT_FOUND)->send();
            return;
        }

        //Verifico se lo stato del torneo è diverso da draft(squadre non confermate) e completed (torneo concluso) 
        if($tournament->status === Tournament::STATUS_DRAFT || $tournament->status === Tournament::STATUS_COMPLETED) {
            Response::error('Impossibile modificare le partite di un torneo terminato o non ancora iniziato', Response::HTTP_BAD_REQUEST)->send();
            return;
        }

        //Verifico chi vince, in base al numero di goal segnati dalle due squadre
        
        if(isset($data['goal_a']) && isset($data['goal_b'])) { //Prima verifico se sono goal_a e goal_b sono presenti nella richiesta
            if($game->goal_a !== $data['goal_a'] || $game->goal_b !== $data['goal_b']) { //Verifico se i goal passati nei dati sono diversi da quelli nel db
                //Verifico che lo status della partita sia ready, non posso decretare il risultato di una partita non ancora inziata o già terminata
                if($game->status !== Game::STATUS_READY) {
                    Response::error('Non puoi modificare il risultato di una partita non ancora cominciata o già terminata.', Response::HTTP_BAD_REQUEST)->send();
                    return;
                }
    
                $goal_a = $data['goal_a']; //Mi salvo il numero di goal della squadra A
                $goal_b = $data['goal_b']; //Mi salvo il numero di goal della squadra b
    
                //Verifico quale squadra ha segnato più goal e decreto il vincitore
                if($goal_a > $goal_b) {
                    $data['winner_id'] = (int)$game->team_a_id; //se la squadra a ha fatto più goal, salvo il suo id come winner id 
                } else if($goal_b > $goal_a) {
                    $data['winner_id'] = (int)$game->team_b_id;
                }
    
                //Dopo aver decretato il vincitore, imposto lo status della partita a conclusa
                $data['status'] = Game::STATUS_PLAYED;
    
                //Imposto lo status del torneo in progress, quindi appena iniziato (se ancora non lo è)
                if($tournament->status !== Tournament::STATUS_IN_PROGRESS) {
                    $tournament->update(array_merge($tournament->toArray(), [
                            "status" => Tournament::STATUS_IN_PROGRESS
                        ]
                    ));
                }
    
                //Se la partita è la finale, imposto il torneo come concluso
                if($game->round === Game::FINAL) {
                    $tournament->update(array_merge($tournament->toArray(), [
                            "status" => Tournament::STATUS_COMPLETED,
                        ]
                    ));
                }
    
                //Assegno alla partita successiva l'id della squadra
    
                //Prima mi accerto che non sia la finale, non esiste una partita successiva alla fine
                if($game->round !== Game::FINAL) {
                    $next_game = Game::find($game->next_game_id); //Primo mi prendo la partita
        
                    if($next_game === null) { //Verifico che esista
                        Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
                        return;
                    }
                        
                    //Verifico se team_a o team_b è null
                    $next_game_data = $next_game->toArray(); //Mi salvo l'oggetto come array associativo
                    
                    if($next_game_data['team_a_id'] === null) {
                        $next_game_data['team_a_id'] = (int)$data['winner_id'];
                    } else if($next_game_data['team_b_id'] === null) {
                        $next_game_data['team_b_id'] = (int)$data['winner_id'];
                    }
                    
                    //Se entramble le partite sono definite, cambio lo stato della partita: da waiting a ready
                    if($next_game_data['team_a_id'] !== null && $next_game_data['team_b_id'] !== null) {
                        $next_game_data['status'] = Game::STATUS_READY;
                    }
                    
                    //Validazione dei nuovi dati
                    $errors = Game::validate(array_merge($next_game->toArray(), $next_game_data));
                    if (!empty($errors)) {
                        Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
                        return;
                    }
                    
                    //Se tutto va a buon fine, faccio l'update di next game
                    $next_game->update($next_game_data);
                    /* setNextGameId($game); */
                }
    
            }

        }

        $game->update($data);

        Response::success($game, Response::HTTP_OK, "Partita aggiornata con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'aggiornamento della partita: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * DELETE /api/games/{id} - Elimina partita
 */
Router::delete('/games/{id}', function($id) {
    try {
        $game = Game::find($id);
        if($game === null) {
            Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $game->delete();

        Response::success(null, Response::HTTP_OK, "Partita eliminata con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'eliminazione della partita: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

//Funzione che assegna alla prossima partita l'id della squadra che ha vinto quella precedente
function setNextGameId(Game $game):void {
    $next_game = Game::find($game->next_game_id); //Primo mi prendo la partita
        
    if($next_game === null) { //Verifico che esista
        Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
        return;
    }
        
    //Verifico se team_a o team_b è null
    $next_game_data = $next_game->toArray(); //Mi salvo l'oggetto come array associativo
    
    if($next_game_data['team_a_id'] === null) {
        $next_game_data['team_a_id'] = $game->winner_id;
    } else if($next_game_data['team_b_id'] === null) {
        $next_game_data['team_b_id'] = $game->winner_id;
    }
    
    //Se entramble le partite sono definite, cambio lo stato della partita: da waiting a ready
    if($next_game_data['team_a_id'] !== null && $next_game_data['team_b_id'] !== null) {
        $next_game_data['status'] = Game::STATUS_READY;
    }
    
    //Validazione dei nuovi dati
    $errors = Game::validate(array_merge($next_game->toArray(), $next_game_data));
    if (!empty($errors)) {
        Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
        return;
    }
    
    //Se tutto va a buon fine, faccio l'update di next game
    $next_game->update($next_game_data);
}

//Funzione che decreta il vincitore
function setWinner(array $data, Game $game):void {
    $goal_a = $data['goal_a'];
    $goal_b = $data['goal_b'];
    
    if($goal_a > $goal_b) {
        $data['winner_id'] = (int)$game->team_a_id; //se la squadra a ha fatto più goal, salvo il suo id come winner id 
    } else if($goal_b > $goal_a) {
        $data['winner_id'] = (int)$game->team_b_id;
    }
    
    //Dopo aver decretato il vincitore, imposto lo status della partita a conclusa
    $data['status'] = Game::STATUS_PLAYED;
}