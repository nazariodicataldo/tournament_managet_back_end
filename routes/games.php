<?php

// CLIENT HTTP REQUEST -> fetch
// BACKEND -> handles request (builds and sends response)
// CLIENT HTTP handles response -> does something

/* Routes per gestione partite */

use App\Models\Game;
use App\Utils\Response;
use App\Utils\Request;
use Pecee\SimpleRouter\SimpleRouter as Router;

/**
 * GET /api/games - Lista partite
 */
Router::get('/games', function () {
    try {
        $games = Game::all();
        Response::success($games)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero della lista partite: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/games/{id} - Lista partita per id
 */
Router::get('/games/{id}', function ($id) {
    try {
        $player = Game::find($id);

        if($player === null) {
            Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        Response::success($player)->send();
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

        $player = Game::create($data);

        Response::success($player, Response::HTTP_CREATED, "Partita creata con successo")->send();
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

        $player = Game::find($id);
        if($player === null) {
            Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $errors = Game::validate(array_merge($data, ['id' => $id]));
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $player->update($data);

        Response::success($player, Response::HTTP_OK, "Partita aggiornata con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'aggiornamento della partita: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * DELETE /api/games/{id} - Elimina partita
 */
Router::delete('/games/{id}', function($id) {
    try {
        $player = Game::find($id);
        if($player === null) {
            Response::error('Partita non trovata', Response::HTTP_NOT_FOUND)->send();
        }

        $player->delete();

        Response::success(null, Response::HTTP_OK, "Partita eliminata con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'eliminazione della partita: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});