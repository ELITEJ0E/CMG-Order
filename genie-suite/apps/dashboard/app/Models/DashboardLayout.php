<?php

namespace App\Models;

use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardId;
use App\Services\Cards\CardRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * A user's My Dashboard as Customise saved it (card-registry.md, A saved
 * layout): the card ids in order, which with the grid's dense flow is the
 * whole layout. A user without a row follows the standard board, so a change
 * to the standard reaches them.
 *
 * @property int $tenant_id
 * @property int $user_id
 * @property list<string> $cards
 * @property int $version
 */
class DashboardLayout extends Model
{
    /** The shape `cards` is stored in. */
    public const VERSION = 1;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'cards',
        'version',
    ];

    protected $casts = [
        'cards' => 'array',
    ];

    /**
     * The board the user sees: their saved cards, else the standard board.
     *
     * @param  array<string, CardDefinitionData>  $offered  the library their plan offers (CardRegistry::forPlan)
     * @return list<CardId>
     */
    public static function boardFor(User $user, CardRegistry $registry, array $offered): array
    {
        $row = self::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->first();

        return $row === null ? CardRegistry::STANDARD_BOARD : self::read($row->cards, $registry, $offered);
    }

    /**
     * Stored ids as cards: a renamed id through the aliases, an unknown one
     * skipped, one the plan doesn't offer hidden. The row is never rewritten,
     * so a plan that comes back brings its cards back.
     *
     * @param  list<string>  $stored
     * @param  array<string, CardDefinitionData>  $offered
     * @return list<CardId>
     */
    public static function read(array $stored, CardRegistry $registry, array $offered): array
    {
        $cards = [];

        foreach ($stored as $id) {
            $card = is_string($id) ? $registry->find($id) : null;

            if ($card !== null && isset($offered[$card->value]) && ! in_array($card, $cards, true)) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    /**
     * Why a board can't be saved, naming the card, or null when it can: every
     * id known, on the board once and offered by the plan, and the cards
     * within the grid's 48 cells (HITL 51 a).
     *
     * @param  list<string>  $ids
     * @param  array<string, CardDefinitionData>  $offered
     */
    public static function problem(array $ids, CardRegistry $registry, array $offered): ?string
    {
        $seen = [];
        $cells = 0;

        foreach ($ids as $id) {
            $card = $registry->find($id);

            if ($card === null) {
                return __('There is no card called :id.', ['id' => $id]);
            }

            $definition = $offered[$card->value] ?? null;

            if ($definition === null) {
                $title = $registry->get($card)->title;

                return $registry->get($card)->available
                    ? __(':card is not in your plan.', ['card' => $title])
                    : __(':card is not available yet.', ['card' => $title]);
            }

            if (isset($seen[$card->value])) {
                return __(':card is on the board twice.', ['card' => $definition->title]);
            }

            $seen[$card->value] = true;
            $cells += $definition->cells();

            if ($cells > CardRegistry::CELLS) {
                return __(':card does not fit: the board would take :cells of its :limit cells.', [
                    'card' => $definition->title,
                    'cells' => $cells,
                    'limit' => CardRegistry::CELLS,
                ]);
            }
        }

        return null;
    }

    /**
     * Save the user's board. The standard board deletes their row instead
     * (HITL 49 a), so they follow the standard again.
     *
     * @param  list<CardId>  $cards
     */
    public static function store(User $user, array $cards): void
    {
        $key = ['tenant_id' => $user->tenant_id, 'user_id' => $user->id];

        if ($cards === CardRegistry::STANDARD_BOARD) {
            self::query()->where($key)->delete();

            return;
        }

        self::query()->updateOrCreate($key, [
            'cards' => array_map(fn (CardId $card) => $card->value, $cards),
            'version' => self::VERSION,
        ]);
    }
}
