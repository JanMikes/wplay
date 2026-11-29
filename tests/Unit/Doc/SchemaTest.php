<?php

declare(strict_types=1);

namespace App\Tests\Unit\Doc;

use App\Doc\AccessDenied;
use App\Doc\JsonObject;
use App\Doc\Json;
use App\Doc\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SchemaTest extends TestCase
{
    private const string DONE_TOURNAMENT = <<<'JSON'
        {
          "id": "t1", "name": "Hrozen #12", "date": "2026-11-20", "place": "U Honzy", "season": "2026/27",
          "seq": 12, "createdAt": 1763650000000, "status": "done", "league": true, "tiebreakBonus": false,
          "levelMin": 12.5, "blinds": "25/50, 50/100",
          "gameIds": ["klasika", "double"], "playerIds": ["p1", "p2", "p3"],
          "scores": {"p1": {"klasika": 10, "double": null}, "p2": {"klasika": 5}, "p3": {}},
          "bonus": {"p1": {"double": 1}},
          "buyIn": 300, "payout": [1000, 500, null], "jackpotFee": 50,
          "live": {
            "gameIndex": 1, "level": 3, "running": false, "startedAt": 1763650000000.5, "remaining": 120000,
            "times": {"p1": 2}, "timeout": {"p": "p2", "until": 1763650030000, "resume": true}
          }
        }
        JSON;

    /** @return array<string, mixed> */
    private static function doc(string $json): array
    {
        return JsonObject::toArray(Json::decode($json));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function validDocs(): iterable
    {
        yield 'done tournament' => ['tournaments', 't1', self::DONE_TOURNAMENT];
        yield 'planned tournament, empty maps' => ['tournaments', 't2', '{"id":"t2","status":"planned","scores":{},"bonus":{},"gameIds":[],"playerIds":[],"buyIn":null,"live":{"timeout":null}}'];
        yield 'game' => ['games', 'double', '{"id":"double","name":"Double","bonus":"2:0","rules":"Pravidla…","order":2,"novinka":true,"author":"p1"}'];
        yield 'game without author' => ['games', 'klasika', '{"id":"klasika","name":"Klasika","bonus":"AA","order":1,"author":null}'];
        yield 'settings/main' => ['settings', 'main', '{"id":"main","liveId":"","paySplit2":[43.3,21.7,35],"jackpotFee":50,"jackpotStart":1200}'];
        yield 'jackpot payout' => ['jackpot', 'j1', '{"id":"j1","pid":"p1","tid":"t1","amount":2500,"ts":1763650000000}'];
        yield 'player' => ['players', 'p1', '{"id":"p1","nick":"Honza","avatar":19,"color":3,"glyph":7,"hidden":false,"pending":false,"uid":"u_0190abc"}'];
        yield 'player without account' => ['players', 'p2', '{"id":"p2","nick":"Pepa","avatar":0,"uid":null}'];
        yield 'proposal' => ['proposals', 'x1', '{"id":"x1","name":"Nová hra","bonus":"","rules":"","by":"p1","uid":"u_1","ts":1763650000000}'];
        yield 'vote' => ['votes', 'p1', '{"pid":"p1","v":{"x1":1,"x2":0}}'];
        yield 'empty vote map' => ['votes', 'p1', '{"pid":"p1","v":{}}'];
    }

    #[DataProvider('validDocs')]
    public function testAcceptsRealDocuments(string $collection, string $id, string $json): void
    {
        Schema::validate($collection, $id, self::doc($json));
        $this->addToAssertionCount(1);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalidDocs(): iterable
    {
        yield 'unknown top-level field' => ['tournaments', 't1', '{"id":"t1","hacked":true}'];
        yield 'unknown nested field' => ['tournaments', 't1', '{"live":{"gameIndex":1,"evil":1}}'];
        yield 'unknown field in timeout' => ['tournaments', 't1', '{"live":{"timeout":{"p":"p1","until":1,"resume":true,"x":1}}}'];
        yield 'player email field' => ['players', 'p1', '{"id":"p1","nick":"A","email":"a@b.cz"}'];
        yield 'wrong type: string for int' => ['tournaments', 't1', '{"seq":"12"}'];
        yield 'wrong type: float for int' => ['jackpot', 'j1', '{"amount":10.5}'];
        yield 'wrong type: int for bool' => ['tournaments', 't1', '{"league":1}'];
        yield 'wrong type: object for list' => ['tournaments', 't1', '{"gameIds":{"a":"b"}}'];
        yield 'wrong type: list for map' => ['tournaments', 't1', '{"scores":[1,2]}'];
        yield 'wrong type: scalar for obj' => ['tournaments', 't1', '{"live":5}'];
        yield 'score above 100' => ['tournaments', 't1', '{"scores":{"p1":{"g1":101}}}'];
        yield 'negative score' => ['tournaments', 't1', '{"scores":{"p1":{"g1":-1}}}'];
        yield 'avatar out of range' => ['players', 'p1', '{"avatar":20}'];
        yield 'vote value 2' => ['votes', 'p1', '{"pid":"p1","v":{"x1":2}}'];
        yield 'bad enum' => ['tournaments', 't1', '{"status":"cancelled"}'];
        yield 'bad date' => ['tournaments', 't1', '{"date":"20.11.2026"}'];
        yield 'string too long' => ['games', 'g', '{"name":"'.str_repeat('x', 41).'"}'];
        yield 'list too long' => ['settings', 'main', '{"paySplit2":[1,2,3,4]}'];
        yield 'invalid map key' => ['tournaments', 't1', '{"scores":{"p 1":{}}}'];
        yield 'invalid id value' => ['jackpot', 'j1', '{"pid":"../x"}'];
        yield 'settings id other than main' => ['settings', 'other', '{"id":"other"}'];
    }

    #[DataProvider('invalidDocs')]
    public function testRejectsInvalidDocuments(string $collection, string $id, string $json): void
    {
        $this->expectException(AccessDenied::class);
        Schema::validate($collection, $id, self::doc($json));
    }

    public function testRejectsUnknownCollection(): void
    {
        $this->expectException(AccessDenied::class);
        Schema::validate('emails', 'x', []);
    }
}
