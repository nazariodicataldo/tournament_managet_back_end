<?php

namespace App\Models;

use App\Traits\WithValidate;
use App\Database\DB;

class Player extends BaseModel {

    use WithValidate;

    public ?string $first_name = null;
    public ?string $last_name = null;
    public ?string $role = null;
    public ?int $number = null;
    public ?int $team_id = null;

    /**
     * Nome della collection
     */
    protected static ?string $table = "players";

    public const ALLOWED_ROLES = ['portiere', 'difensore', 'centrocampista', 'attaccante']; //lista di ruoli accettati

    public function __construct(array $data = []) {
        parent::__construct($data);
    }

    protected static function validationRules(): array {
        return [
            "first_name" => ["required", "min:2", "max:30"],
            "last_name" => ["required", "min:2", "max:30"],
            "role" => ['required', "min:2", "max:20", function($field, $value, $data) {
                if($value !== null && $value !== '') {
                    //Validazione sul ruolo: il valore deve essere ammissibile
                    if(!in_array(strtolower($value), self::ALLOWED_ROLES)) {
                        return "Il valore $value non è tra i ruoli ammessi: " . implode(", ", self::ALLOWED_ROLES);
                    }
                }
            }],
            "number" => ['sometimes', "min:1", "max:99", function($field, $value, $data) {
                //Validazione sul numero di maglia
                //Un calciatore senza squadra non può avere un numero di maglia
                //Due calciatori della stessa squadra non possono avere lo stesso numero di maglia

                if(!isset($data['team_id'])) { //Prima verifico se è settato l'id della squadra e quindi se il giocatore appartiene ad una squadra o meno
                    if($value !== null && $value !== '') { //Se team_id non è settato, ma il numero di maglia si, va in errore
                        return "Un calciatore non associato a nessuna squadra non può avere un numero di maglia";
                    }
                } else {
                    //Se il team_id è settato ma il numero di maglia no, va in errore, in quel caso numero di maglia diventa attributo obbligatorio
                    if($value === null || $value === '') {
                        return "Selezionare un numero di maglia";
                    } else {
                        //Verifico se esiste un giocatore che gioca in quella squadra e ha quel numero di maglia
                        $player = static::findByNumberAndTeam($value, $data['team_id']);
                        //Verifico se si tratta dello stesso giocatore, confrontando i 2 id
                        $is_same_player = $player !== null && isset($data['id']) && $player->id === (int)$data['id'];
                        //Se è lo stesso, nessun errore altrimenti il numero di maglia non è valido                
                        return $player !== null && !$is_same_player ? "Il numero di maglia $value è già in uso" : null;
                    }
                }
                
            }],
            "team_id" => ['sometimes', "min:1", function($field, $value, $data) {
                //Validazione sull'esistenza del team
                if($value !== null && $value !== '') {
                    $team = Team::find((int)$value);

                    //Se il team non esiste va in errore
                    return $team === null ? "Squadra inesistente" : null;
                }

            }]
        ];
    }

    public static function findByNumberAndTeam(int $number, int $team_id): ?static
    {
        $result = DB::select("SELECT * FROM " . static::getTableName() . " WHERE number = :number AND team_id = :team_id", [
            'number' => $number,
            'team_id' => $team_id
            ]);
        return $result ? new static($result[0]) : null;
    }

    protected function team() {
        return $this->belongsTo(Team::class);
    }

}