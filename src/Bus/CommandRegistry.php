<?php

declare(strict_types=1);

namespace App\Bus;

use App\Account\IssueClaimLink;
use App\Game\CastVote;
use App\Game\DeleteProposal;
use App\Game\SaveGame;
use App\Game\SaveProposal;
use App\Jackpot\DeleteJackpotPayout;
use App\Jackpot\PayOutJackpot;
use App\Jackpot\UpdateJackpotSettings;
use App\Player\ApprovePlayer;
use App\Player\CreatePlayer;
use App\Player\DeletePlayer;
use App\Player\RejectRegistration;
use App\Player\UpdatePlayerProfile;
use App\Tournament\CreateTournament;
use App\Tournament\DeleteTournament;
use App\Tournament\FinishTournament;
use App\Tournament\LiveTableAction;
use App\Tournament\RecordGameResult;
use App\Tournament\SetBonus;
use App\Tournament\StartLiveTable;
use App\Tournament\UpdateTournamentSettings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Commands callable over POST /api/command/{name}. The account commands (RegisterPlayer,
 * ClaimProfile, RequestPasswordReset) go through /api/auth/* because they sign people in
 * and are rate-limited. Every name here is documented in docs/DOMAIN.md (enforced by a test).
 */
final class CommandRegistry
{
    /** @var array<string, class-string<Command>> */
    public const array COMMANDS = [
        'CreateTournament' => CreateTournament::class,
        'UpdateTournamentSettings' => UpdateTournamentSettings::class,
        'DeleteTournament' => DeleteTournament::class,
        'StartLiveTable' => StartLiveTable::class,
        'LiveTableAction' => LiveTableAction::class,
        'RecordGameResult' => RecordGameResult::class,
        'SetBonus' => SetBonus::class,
        'FinishTournament' => FinishTournament::class,
        'PayOutJackpot' => PayOutJackpot::class,
        'DeleteJackpotPayout' => DeleteJackpotPayout::class,
        'UpdateJackpotSettings' => UpdateJackpotSettings::class,
        'SaveGame' => SaveGame::class,
        'SaveProposal' => SaveProposal::class,
        'DeleteProposal' => DeleteProposal::class,
        'CastVote' => CastVote::class,
        'CreatePlayer' => CreatePlayer::class,
        'UpdatePlayerProfile' => UpdatePlayerProfile::class,
        'DeletePlayer' => DeletePlayer::class,
        'RejectRegistration' => RejectRegistration::class,
        'ApprovePlayer' => ApprovePlayer::class,
        'IssueClaimLink' => IssueClaimLink::class,
    ];

    public static function build(string $name, Payload $payload): Command
    {
        $class = self::COMMANDS[$name] ?? throw new NotFoundHttpException("Neznámý příkaz {$name}.");

        return $class::fromPayload($payload);
    }
}
