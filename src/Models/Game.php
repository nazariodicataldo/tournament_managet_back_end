<?php

namespace App\Models;

use App\Traits\WithValidate;
use DateTime;

class Game extends BaseModel {

    use WithValidate;

    public ?string $start = null;
    public ?string $round = null;
    public ?string $status = null;
    public ?int $team_a_id = null;
    public ?int $team_b_id = null;
    public ?int $goal_a = null;
    public ?int $goal_b = null;
    public ?int $winner_id = null;
    public ?int $tournament_id = null;
    public ?int $next_game_id = null;

    /**
     * Nome della collection
     */
    protected static ?string $table = "games";

    //Costante con i nomi dei round ammessi
    public const ROUND_16 = 'ottavi';
    public const QUARTER_FINALS = 'quarti';
    public const SEMIFINAL = 'semifinale';
    public const FINAL = 'finale';
    public const ALLOWED_ROUNDS = [self::ROUND_16, self::QUARTER_FINALS, self::SEMIFINAL, self::FINAL];


    //Constante con tutti gli stati ammessi
    public const STATUS_WAITING = 'waiting'; // -> mancano una o più squadre
    public const STATUS_READY = 'ready'; // -> entrambe presenti
    public const STATUS_PLAYED = 'played'; // -> risultato inserito
    public const ALLOWED_STATUS = [self::STATUS_WAITING, self::STATUS_READY, self::STATUS_PLAYED];

    public function __construct(array $data = []) {
        parent::__construct($data);
    }

    //Ritorna i cambiamenti di stato possibili per ogni status della partita
    public function getAvailableTransitions(): ?string {
        
        if($this->status === static::STATUS_WAITING) {
            //waiting → ready
            return static::STATUS_READY;
                
        } else if($this->state === static::STATUS_READY) {
            //ready → played
            return static::STATUS_PLAYED;

        } else {
            //Se è played, la partite è terminata e non può cambiare in un altro stato
            return null;
        }
    }

    //Verifica se è possibile cambiare lo stato
    public function canTransitionTo(string $new_state): bool { //Type può essere sia per round che status

        //Verifica per ogni stato
        //Se ritorna uno stato disponi○ile, verifica che il nuovo status sia uguale a quello tornato dalla funzione 
            if($this->getAvailableTransitions() !== null && $new_state === $this->getAvailableTransitions()) {
            return true;
        } else {
            return false;
        }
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
            "status" => ['sometimes', 'min:2', 'max:10', function($field, $value, $data) {
                //Validazione sullo stato di una partita: deve essere tra i valori ammissibili e la transizione di stato deve essere valida
                if($value !== null && $value !== '') {

                    //Se lo stato passato non è tra i valori ammessi, ritorna errore
                    if(!in_array(strtolower(trim($value)), static::ALLOWED_STATUS)) {
                        return "Il valore $value non è tra i valori ammessi:" . implode(", ", static::ALLOWED_STATUS);
                    } else if(isset($data['id'])) { ///Verifico prima se è presente l'id, nella create questo valore non è presente e quindi questo passaggio è superfluo
                        //Mi prendo l'oggetto in questione 
                        $game = Game::find((int)$data['id']); 

                        //Controllo se lo status corrente è diverso da quello passato e se la transizione è valida
                        if($game !== null && $game->status !== $value && !$game->canTransitionTo($value)) {
                            return "Impossibile cambiare lo stato della partita, $value deve essere tra i valori ammissibili: " . implode($this->getAvailableTransitions());
                        }   
                    } else return null;                    
                }
            }],
            "round" => ["required", "min:2", "max:20", function($field, $value, $data) {
                //Validazione sul nome del round: deve essere uno tra i nomi ammissibili
                if($value !== null && $value !== '') {
                    //Se lo stato passato non è tra i valori ammessi, ritorna errore
                    if(!in_array(strtolower(trim($value)), static::ALLOWED_ROUNDS)) {
                        return "Il valore $value non è tra gli ammessi: " . implode(", ", static::ALLOWED_ROUNDS);
                    }
                }
            }],
            "team_a_id" => ['required', 'numeric',"min:1", function($field, $value, $data) {
                //Validazione sulla squadra A: deve esistere e deve essere diversa dalla squadra B
                if($value !== null && $value !== '') {
                    //Verifico che le due squadre sono diverse
                    if((int)$value === (int)$data['team_b_id']) {
                        return "Le due squadre devono essere diverse";
                    }
                    //Trovo la squadra
                    $team = Team::find((int)$value);
                    return $team === null ? "La squadra non esiste" : null; 
                }
            }],
            "team_b_id" => ['required', 'numeric',"min:1", function($field, $value, $data) {
                //Validazione sulla squadra B: deve esistere e deve essere diversa dalla squadra A
                if($value !== null && $value !== '') {
                    //Verifico che le due squadre sono diverse
                    if((int)$value === (int)$data['team_a_id']) {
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
            "winner_id" => ['sometimes', "min:1", function($field, $value, $data) {
                //Validazione sull'esistenza del team
                if($value !== null && $value !== '') {
                    $team = Team::find((int)$value);

                    //Se il team non esiste va in errore
                    return $team === null ? "Squadra inesistente" : null;
                }

            }],
            "next_game_id" => ['sometimes', "min:1", function($field, $value, $data) {
                //Validazione sull'esistenza della prossima partita
                if($value !== null && $value !== '') {

                    //Verifico che next_game_id sia diverso dall'id della partita corrente
                    if((int)$value === (int)$data['next_game_id']) {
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

    protected function tournament() {
        return $this->belongsTo(Tournament::class);
    }

    public function teamA()
    {
        return $this->belongsTo(Team::class, 'team_a_id');
    }

    public function teamB()
    {
        return $this->belongsTo(Team::class, 'team_b_id');
    }

    public function winner()
    {
        return $this->belongsTo(Team::class, 'winner_id');
    }

    // Partita successiva (semifinale, finale, ecc.)
    public function nextMatch()
    {
        return $this->belongsTo(self::class, 'next_game_id');
    }
}