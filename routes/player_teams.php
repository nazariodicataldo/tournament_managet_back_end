<?php 

/* Routes per gestione dei giocatori di una squadra */

use App\Models\Player;
use App\Models\Team;
use App\Utils\Response;
use App\Utils\Request;
use Pecee\SimpleRouter\SimpleRouter as Router;

/**
 * GET /api/teams/{id}/players - Lista giocatori di una squadra
 */
Router::get('/teams/{id}/players', function ($id) {
    try {
        $team = Team::find($id);

        if($team === null) {
            Response::error('Squadra non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $players = $team->players();

        $team_array = $team->toArray();

        $team_array['players'] = $players;

        Response::success($team_array)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista squadre: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/teams/{id}/players - Crea nuovo giocatora e lo associa direttamente alla squadra
 */
Router::post('/teams/{id}/players', function ($id) {
    try {
        //Prima mi recupero la squadra e verifico che esiste
        $team = Team::find($id);

        if($team === null) {
            Response::error('Squadra non trovata', Response::HTTP_NOT_FOUND)->send();
            return;
        }

        $request = new Request();
        $data = $request->json();

        //Aggiungo ai dati l'id del team
        $data['team_id'] = (int)$id;

        // Validazione
        $errors = Player::validate($data);
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $player = Player::create($data);

        Response::success($player, Response::HTTP_CREATED, "Giocatore creato e aggiunto alla squadra")->send();
    } catch (\Exception $e) {
        Response::error('Errore durante la creazione della nuova squadra: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * PUT-PATCH /api/teams/{id}/players - Modifica giocatore di una squadra
 */
/* Router::match(['put', 'patch'], '/teams/{team_id}/players/{player_id}', function($team_id, $player_id) {
    try {
        //Prima mi recupero la squadra e verifico che esiste
        $team = Team::find($team_id);

        if($team === null) {
            Response::error('Squadra non trovata', Response::HTTP_NOT_FOUND)->send();
            return;
        }

        $request = new Request();
        $data = $request->json();

        //Recupero il giocatore e verifico che esiste
        $player = Player::find($player_id);
        if($player === null) {
            Response::error('Giocatore non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        //Aggiungo ai dati l'id del team
        $data['team_id'] = (int)$team_id;

        $errors = Player::validate(array_merge($player->toArray(), $data));
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $player->update($data);

        Response::success($player, Response::HTTP_OK, "Giocatore aggiornato con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'aggiornamento della squadra: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
}); */

/**
 * DELETE /api/teams/{id}/players - Rimuove giocatore da una squadra
 */
Router::delete('/teams/{team_id}/players/{player_id}', function($team_id, $player_id) {
    try {

        //Verifico che la squadra esista
        $team = Team::find($team_id);
        if($team === null) {
            Response::error('Squadra non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        //Mi prendo il giocatore
        $player = Player::find($player_id);
        if($player === null) {
            Response::error('Giocatore non trovato', Response::HTTP_NOT_FOUND)->send();
        }

        //Setto semplicemente a null la foreign key
        $player_data = $player->toArray();
        $player_data['team_id'] = null;

        $player->update($player_data);

        Response::success(null, Response::HTTP_OK, "Giocatore rimosso dalla squadra")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'eliminazione della squadra: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});