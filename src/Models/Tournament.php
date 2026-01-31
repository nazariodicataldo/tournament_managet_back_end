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
    public ?int $partecipants_number = null;
    public ?string $description = null;

    /**
     * Nome della collection
     */
    protected static ?string $table = "tournaments";

    public function __construct(array $data = []) {
        parent::__construct($data);
    }

    protected static function validationRules(): array {
        return [
            "name" => ["required", "min:2", "max:30"],
            "year" => ["required", "numeric", "min:1901", "max:2029"],
            "place" => ['required', "min:2", "max:40"],
            "status" => ['required', "min:2", "max:20"],
            "partecipants_number" => ['required', 'numeric', "min:2", "max:16", function($field, $value) {
                if($value !== null && $value !== '') {
                    //Controlliamo se il numero non è una potenza di 2
                    $is_power_of_two = ($$value & ($value - 1)) === 0;
                    if(!$is_power_of_two) {
                        return "Il valore $value non è una potenza di 2";
                    }
                }
            }],
            "description" => ['sometimes', 'min:2', "max:255"]
        ];
    }
}