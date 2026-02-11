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
                    if($team === null) {
                        return "Squadra inesistente";
                    } 

                    //Verifico se la squadra è stata già iscritta al torneo
                    $is_already_registered = TeamTournament::findByTournamentAndTeam((int)$data['tournament_id'], $value);

                    //Se ritorna un oggetto, vuol dire che la squadra già esiste
                    if($is_already_registered !== null) {
                        return "Squadra già iscritta al torneo";
                    }

                    //se il team esiste, esso deve avere almeno 5 giocatori in rosa per iscriversi
                    $players = $team->players(); //mi prendo i giocatori collegati alla squadra

                    //verifico quanti giocatori sono presente e se sono meno di 5, va in errore
                    if(count($players) < 5) {
                        return "La squadra deve essere composta da almeno 5 giocatori per essere iscritta al torneo";
                    }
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

    public static function findByTournamentAndTeam(int $tournament_id, int $team_id): ?static
    {
        $result = DB::select(
            "SELECT * FROM " . static::getTableName() . " WHERE tournament_id = :tournament_id AND team_id = :team_id",
            [
                'tournament_id' => $tournament_id,
                'team_id' => $team_id
            ]
        );
        return !empty($result) ? new static($result[0]) : null;
    }

    public function save(): void
    {
        $existing = static::findByTournamentAndTeam($this->tournament_id, $this->team_id);

        $bindings = array_filter($this->toArray(), fn($key) => $key !== 'id' && $key !== 'created_at' && $key !== 'updated_at', ARRAY_FILTER_USE_KEY);
        $columns = array_keys($bindings);
        $placeholders = array_map(fn($col) => ":$col", $columns);

        if ($existing === null) {
            // INSERT
            DB::insert("INSERT INTO " . static::getTableName() . "(" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")", $bindings);
        } else {
            // UPDATE
            $bindings['updated_at'] = date('Y-m-d H:i:s');
            $columns[] = 'updated_at';
            $columnWithValues = array_map(fn($col) => "{$col} = :{$col}", $columns);
            DB::update("UPDATE " . static::getTableName() . " SET " . implode(', ', $columnWithValues) . " WHERE tournament_id = :tournament_id AND team_id = :team_id", $bindings);
        }
    }

    public function delete(): int
    {
        return DB::delete("DELETE FROM " . static::getTableName() . " WHERE tournament_id = :tournament_id AND team_id = :team_id", [
            "tournament_id" => $this->tournament_id,
            "team_id" => $this->team_id
        ]);
    }

    protected function team() {
        return $this->belongsTo(Team::class);
    }

    protected function tournament() {
        return $this->belongsTo(Tournament::class);
    }

}