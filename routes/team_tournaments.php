<?php

// CLIENT HTTP REQUEST -> fetch
// BACKEND -> handles request (builds and sends response)
// CLIENT HTTP handles response -> does something

/* Routes per gestione giocatori */

use App\Database\DB;
use App\Utils\Response;
use App\Models\Player;
use App\Models\Team;
use App\Models\TeamTournament;
use App\Models\Tournament;
use App\Utils\Request;
use Pecee\SimpleRouter\SimpleRouter as Router;

/**
 * GET /api/tournaments/{id}/teams - Lista squadre di un torneo
 */
Router::get('/tournaments/{id}/teams', function ($id) {
    try {
        //Mi recupero il torneo e verifico che esiste
        $tournament = Tournament::find($id);

        if ($tournament === null) {
            Response::error("Torneo non trovato", Response::HTTP_NOT_FOUND)->send();
            return;
        }

        //Mi prendo i team_tournaments, filtrando per l'id del torneo
        $team_tournaments = TeamTournament::where('tournament_id', '=', $id);

        //Mi prendo tutte le squadre collegate
        $result = [];
        foreach ($team_tournaments as $t) {
            $team_tournaments_data = $t->toArray();
            $team = Team::find($t->team_id);
            if ($team !== null) {
                $team_tournaments_data['team'] = $team->toArray(); //Mi prendo l'oggetto Team
            }
            $result[] = $team_tournaments_data;
        }

        Response::success($result)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero delle squadre iscritte al torneo: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * GET /api/tournaments/{id}/free_teams - Lista di squadre non ancora iscritte al torneo 
 */
Router::get('/tournaments/{id}/free_teams', function ($id) {
    try {
        //Mi recupero il torneo e verifico che esiste
        $tournament = Tournament::find($id);

        if ($tournament === null) {
            Response::error("Torneo non trovato", Response::HTTP_NOT_FOUND)->send();
            return;
        }

        //Mi prendo le squadre che non sono iscritte al torneo, filtrando per l'id del torneo
        $free_teams = DB::select("SELECT id FROM teams WHERE id NOT IN 
            (SELECT team_id FROM team_tournaments WHERE tournament_id = :tournament_id)", [
                    "tournament_id" => (int)$id
                ]);

        //Itero sull'array associativo risultante
        $result = [];
        foreach ($free_teams as $free_team) {
            $team = Team::find($free_team['id']); //mi prendo l'oggetto team dal team_id
            $result[] = $team;
        }

        Response::success($result)->send();
    } catch (\Exception $e) {
        Response::error('Errore nel recupero delle squadre iscritte al torneo: ' . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * POST /api/tournaments/{id}/teams - Inserisce nuova al torneo
 */
Router::post('/tournaments/{id}/teams', function ($id) {
    try {
        //Mi recupero il torneo e verifico che esiste
        $tournament = Tournament::find($id);

        if ($tournament === null) {
            Response::error("Torneo non trovato", Response::HTTP_NOT_FOUND)->send();
            return;
        }

        //Verifico se il torneo ha raggiunto il numero di squadre
        $teams_count = count(TeamTournament::where('tournament_id', '=', $id)); //numero di record che hanno l'id del torneo

        if($teams_count === $tournament->participants_number) {
            Response::error('Impossibile iscrivere la squadra. Il torneo ha raggiunto il numero massimo di partecipanti.', Response::HTTP_BAD_REQUEST)->send();
            return;
        }

        $request = new Request();
        $data = $request->json();

        // Aggiungo tournament_id ai dati per la validazione
        $data['tournament_id'] = (int)$id;
        
        // Verifico che il team_id sia stato passato e esista nel db
        if (!isset($data['team_id'])) {
            Response::error('team_id è obbligatorio', Response::HTTP_BAD_REQUEST)->send();
            return;
        }

        // Mi salvo l'id del team
        $team_id = $data['team_id'];

        $team = Team::find($team_id);
        if ($team === null) {
            Response::error("Squadra non trovata", Response::HTTP_NOT_FOUND)->send();
            return;
        }
        
        // Validazione
        $errors = TeamTournament::validate($data);
        if (!empty($errors)) {
            Response::error('Errore di validazione', Response::HTTP_BAD_REQUEST, $errors)->send();
            return;
        }

        $team_tournament = TeamTournament::create($data);

        $team_tournament_data = $team_tournament->toArray();

        $team_tournament_data['team'] = $team->toArray();

        Response::success($team_tournament_data, Response::HTTP_CREATED, "Squadra iscritta al torneo con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante l'iscrizione della squadra al torneo: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});

/**
 * DELETE /api/tournaments/{tournament_id}/teams/{team_id} - Rimuovere squadra dal torneo
 */
Router::delete('/tournaments/{tournament_id}/teams/{team_id}', function($tournament_id, $team_id) {
    try {

        //Mi recupero il team_tournament tramide id
        $team_tournament = TeamTournament::findByTournamentAndTeam($tournament_id, $team_id);

        //Verifico che non sia null
        if($team_tournament === null) {
            Response::error("Iscrizione al torneo non trovata", Response::HTTP_NOT_FOUND)->send();
            return;
        }

        //Verifico che lo status del torneo sia draft, quindi non ancora iniziato
        $tournament = Tournament::find($tournament_id); //prima mi prendo il torneo

        //Verifico che non sia null
        if($tournament === null) {
            Response::error("Torneo non trovato", Response::HTTP_NOT_FOUND)->send();
            return;
        }

        if($tournament->status !== 'draft') {
            Response::error("Il torneo è gia inziato. Impossible rimuovere la squadra", Response::HTTP_BAD_REQUEST)->send();
            return;
        }

        //Se tutto va a buon fine, posso rimuovere la squadra
        $team_tournament->delete();

        Response::success(null, Response::HTTP_OK, "Squadra rimossa dal torneo con successo")->send();
    } catch (\Exception $e) {
        Response::error("Errore durante la rimozione della squadra dal torneo: " . $e->getMessage() . " " . $e->getFile() . " " . $e->getLine(), Response::HTTP_INTERNAL_SERVER_ERROR)->send();
    }
});