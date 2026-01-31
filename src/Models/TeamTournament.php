<?php

namespace App\Models;

use App\Traits\WithValidate;
use App\Database\DB;

class TeamTournament extends BaseModel {

    use WithValidate;

    public ?int $team_id = null;
    public ?int $tournament_id = null;

    /**
     * Nome della collection
     */
    protected static ?string $table = "team_tournaments"; //tabella pivot

    public function __construct(array $data = []) {
        parent::__construct($data);
    }

    protected static function validationRules(): array {
        return [
            "team_id" => ['required', "min:1", function($field, $value, $data) {
                //Validazione sull'esistenza del team
                if($value !== null && $value !== '') {
                    $team = Team::find((int)$value);

                    //Se il team non esiste va in errore
                    return $team === null ? "Squadra inesistente" : null;
                }

            }],
            "tournament_id" => ['required', 'min:1', function($field, $value, $data) {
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