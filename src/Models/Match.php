<?php

namespace App\Models;

use App\Traits\WithValidate;
use App\Database\DB;
use DateTime;

class Game extends BaseModel {

    use WithValidate;

    public ?string $start = null;
    public ?string $round = null;
    public ?int $team_a = null;
    public ?int $team_b = null;
    public ?int $goal_a = null;
    public ?int $goal_b = null;
    public ?int $winner = null;
    public ?int $tournament_id = null;
    public ?int $next_match_id = null;

    /**
     * Nome della collection
     */
    protected static ?string $table = "matches";

    //Costante con i nomi dei round ammessi
    public const ALLOWED_ROUNDS = ['ottavi', 'quarti', 'semifinale', 'finale'];

    public function __construct(array $data = []) {
        parent::__construct($data);
    }

    protected static function validationRules(): array {
        return [
            "start" => ["sometimes", 'datetime', function($field, $value, $data) {
                //Validazione sulla data della partita: l'anno deve essere uguale a quello del torneo
                if($value !== null && $value !== '') {
                    //Estraggo l'anno dalla data della partita
                    $date = DateTime::createFromFormat("Y-m-d", $value);
                    $year = (int)$date->format('Y');

                    //Mi prendo l'anno del torneo
                    $tournament = Tournament::find((int)$data['tournament_id']);
                    return $tournament !== null && $year !== $tournament->year ? "Anno della partita superiore a quello del torneo" : null;
                }
            }],
            "round" => ["required", "min:2", "max:20", function($field, $value, $data) {
                //Validazione sul nome del round: deve essere uno tra i nomi ammissibili
                if($value !== null && $value !== '') {
                    if(!in_array(strtolower($value), self::ALLOWED_ROUNDS)) {
                        return "Il valore $value non è tra gli ammessi: " . implode(", ", self::ALLOWED_ROUNDS);
                    }
                }
            }],
            "team_a" => ['required', 'numeric',"min:1", function($field, $value, $data) {
                //Validazione sulla squadra A: deve esistere e deve essere diversa dalla squadra B
                if($value !== null && $value !== '') {
                    //Verifico che le due squadre sono diverse
                    if((int)$value === (int)$data['team_b']) {
                        return "Le due squadre devono essere diverse";
                    }
                    //Trovo la squadra
                    $team = Team::find((int)$value);
                    return $team === null ? "La squadra non esiste" : null; 
                }
            }],
            "team_b" => ['required', 'numeric',"min:1", function($field, $value, $data) {
                //Validazione sulla squadra B: deve esistere e deve essere diversa dalla squadra A
                if($value !== null && $value !== '') {
                    //Verifico che le due squadre sono diverse
                    if((int)$value === (int)$data['team_a']) {
                        return "Le due squadre devono essere diverse";
                    }
                    //Trovo la squadra
                    $team = Team::find((int)$value);
                    return $team === null ? "La squadra non esiste" : null; 
                }
            }],
            "goal_a" => ['sometimes', "numeric", "min:0", "max:10", function($field, $value, $data) {
                //Validazione sul gol: il numero di goal deve essere diverso dal numero di goal dell'altra squadra
                //Essendo un torneo a scontro diretto, le partite non possono terminare in pareggio
                if($value !== null && $value !== '') {

                    if((int)$value === (int)$data['goal_b']) {
                        return "Le due squadre non possono avere lo stello numero di goal";
                    }
                }
            }],
            "goal_b" => ['sometimes', "numeric", "min:0", "max:10", function($field, $value, $data) {
                //Validazione sul gol: il numero di goal deve essere diverso dal numero di goal dell'altra squadra
                //Essendo un torneo a scontro diretto, le partite non possono terminare in pareggio
                if($value !== null && $value !== '') {

                    if((int)$value === (int)$data['goal_a']) {
                        return "Le due squadre non possono avere lo stello numero di goal";
                    }
                }
            }],
            "winner" => ['sometimes', "min:1", function($field, $value, $data) {
                //Validazione sull'esistenza del team
                if($value !== null && $value !== '') {
                    $team = Team::find((int)$value);

                    //Se il team non esiste va in errore
                    return $team === null ? "Squadra inesistente" : null;
                }

            }],
            "next_match_id" => ['sometimes', "min:1", function($field, $value, $data) {
                //Validazione sull'esistenza della prossima partita
                if($value !== null && $value !== '') {

                    //Verifico che next_match_id sia diverso dall'id della partita corrente
                    if((int)$value === (int)$data['next_match_id']) {
                        return "La partita seguente deve essere diversa dalla partita corrente";
                    }
                    $game = Game::find((int)$value);

                    //Se il team non esiste va in errore
                    return $game === null ? "Partita inesistente" : null;
                }

            }],
            "tournament_id" => ['required', 'numeric', 'min:1', function($field, $value, $data) {
                //Validazione sull'esistenza del torneo
                if($value !== null && $value !== '') {
                    $tournament = Tournament::find((int)$value);

                    //Se il team non esiste va in errore
                    return $tournament === null ? "Torneo inesistente" : null;
                }
            }]
        ];
    }
}