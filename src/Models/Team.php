<?php

namespace App\Models;

use App\Traits\WithValidate;
use App\Database\DB;

class Team extends BaseModel {

    use WithValidate;

    public ?string $name = null;
    public ?string $color = null;
    public ?string $icon = null;

    /**
     * Nome della collection
     */
    protected static ?string $table = "teams";

    public function __construct(array $data = []) {
        parent::__construct($data);
    }

    protected static function validationRules(): array {
        return [
            "name" => ["required", "min:2", "max:30", function($field, $value, $data) {
                if($value !== null && $value !== '') {
                    $team = static::findByName($value);
                    $isSameTeam = $team !== null && isset($data['id']) && $team->id === (int)$data['id'];
                    return $team !== null && !$isSameTeam ? "Il nome $value è già in uso" : null;
                }
            }],
            "color" => ["required", "min:7", "max:7"],
            "icon" => ['required', "min:2", "max:30"]
        ];
    }

    public static function findByName(string $name): ?static
    {
        $result = DB::select("SELECT * FROM " . static::getTableName() . " WHERE name = :name", ['name' => $name]);
        return $result ? new static($result[0]) : null;
    }

    public function players() {
        return $this->hasMany(Player::class);
    }

    protected function teamTournaments() {
        return $this->hasMany(TeamTournament::class);
    }

    public function matchesAsTeamA()
    {
        return $this->hasMany(Game::class, 'team_a_id');
    }

    public function matchesAsTeamB()
    {
        return $this->hasMany(Game::class, 'team_b_id');
    }

    public function matchesWon()
    {
        return $this->hasMany(Game::class, 'winner_id');
    }
}