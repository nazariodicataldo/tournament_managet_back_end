<?php

namespace App\Models;

use App\Traits\WithValidate;
use App\Database\DB;

class Tournament extends BaseModel {

    use WithValidate;

    public ?string $name = null;
    public ?int $year = null;
    public ?string $place = null;
    public ?string $status = null;
    public ?int $participants_number = null;
    /**
     * Nome della collection
     */
    protected static ?string $table = "tournaments";

    //Costante con i nomi dei round ammessi
    public const STATUS_DRAFT = 'draft'; // -> torneo creato, squadre incomplete
    public const STATUS_READY = 'ready'; // -> squadre complete, sorteggi generabili
    public const STATUS_IN_PROGRESS = 'in_progress'; // -> sorteggi creati, torneo iniziato
    public const STATUS_COMPLETED = 'completed'; // -> finale giocata, torneo terminato
    public const ALLOWED_STATUS = [self::STATUS_DRAFT, self::STATUS_READY, self::STATUS_IN_PROGRESS, self::STATUS_COMPLETED];

    public function __construct(array $data = []) {
        parent::__construct($data);
    }

    //Ritorna i cambiamenti di stato possibili per ogni status del torneo
    public function getAvailableTransitions(): ?string {
        
        if($this->status === self::STATUS_DRAFT) {
            //draft → ready
            return self::STATUS_READY;
                
        } else if($this->state === self::STATUS_READY) {
            //ready → in progress
            return self::STATUS_IN_PROGRESS;

        } else if($this->state === self::STATUS_IN_PROGRESS) {
            //in progress → completed
            return self::STATUS_COMPLETED;
        } else {
            //Se è completed, il torneo è terminato e non può cambiare in un altro stato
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
            "name" => ["required", "min:2", "max:30"],
            "year" => ["required", "numeric", "min:1901", "max:2029"],
            "place" => ['required', "min:2", "max:40"],
            "status" => ['sometimes', "min:2", "max:20", function($field, $value, $data) {
                //Validazione sullo stato di un torneo: deve essere tra i valori ammissibili e la transizione di stato deve essere valida
                if($value !== null && $value !== '') {

                    //Se lo stato passato non è tra i valori ammessi, ritorna errore
                    if(!in_array(strtolower(trim($value)), static::ALLOWED_STATUS)) {
                        return "Il valore $value non è tra i valori ammessi:" . implode(", ", static::ALLOWED_STATUS);
                    } else if(isset($data['id'])) { ///Verifico prima se è presente l'id, nella create questo valore non è presente e quindi questo passaggio è superfluo
                        //Mi prendo l'oggetto in questione 
                        $tournament = Tournament::find((int)$data['id']); 

                        //Controllo se lo status corrente è diverso da quello passato e se la transizione è valida
                        if($tournament !== null && $tournament->status !== $value && !$tournament->canTransitionTo($value)) {
                            return "Impossibile cambiare lo stato del torneo, $value deve essere tra i valori ammissibili: " . ($tournament->getAvailableTransitions());
                        }   
                    } else return null;                    
                }
            }],
            "participants_number" => ['required', 'numeric', "min:2", "max:16", function($field, $value, $data) {
                if($value !== null && $value !== '') {
                    //Controlliamo se il numero non è una potenza di 2
                    $is_power_of_two = ($value & ($value - 1)) === 0;
                    if(!$is_power_of_two) {
                        return "Il valore $value non è una potenza di 2";
                    }

                    //Se devo abbassare il numero di partecipanti, bisogna eliminare le squadre in eccesso
                    if(isset($data['id'])) { //prima verifico che l'id sia settatto, quindi questo controllo agirà in fase di update dove l'id è definito
                        $tournament_id = $data['id'];
                        $teams = TeamTournament::where("tournament_id", "=", "$tournament_id");

                        //conto il numero di occorrenze e quindi squadre già iscritte
                        $registered_teams = count($teams);

                        //se questo è superiore al nuovo numero di partecipanti, la validazione va in errore
                        if($registered_teams > $value) {
                            return "Devi rimuovere le squadre in eccesso prima di abbassare il numero di partecipanti";
                        }

                    }
                }
            }]
        ];
    }

    public function games() {
        return $this->hasMany(Game::class);
    }

    public function teamTournaments() {
        return $this->hasMany(TeamTournament::class);
    }
}