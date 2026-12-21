<?php

namespace App\Services\AiData\OpenApi;

use App\Data\Cards\Area;
use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardFilter;
use App\Data\Shared\Coverage;
use App\Services\AiData\Cards\AiCards;
use App\Services\AiData\Cards\CardFilters;
use App\Services\AiData\Cards\CardParams;
use App\Services\AiData\Cards\CardShapes;
use App\Services\AiData\EntityKind;
use App\Services\AiData\MaskToken;
use App\Services\AiData\Shapes\Components;
use App\Services\Cards\CardRegistry;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Path;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use Dedoc\Scramble\Support\Generator\Tag;
use Illuminate\Validation\ValidationException;

/**
 * The cards in Scramble's document of the AI data API (ADR-042, plan stage 3, 6; ADR-026). From the routes alone
 * Scramble infers one `cards/{card}`, which says nothing of what each card answers, so this document transformer
 * writes the cards in its place from the card registry and each card's Shape: one operation per card, its
 * parameters as enums, its response schema from its Data classes' AI transformers, and the batch, whose items are a
 * `oneOf` keyed by `card`. A card added to the registry and CardShapes appears here with no API code. The other
 * routes (masking, the document itself) stay as Scramble infers them; every route is behind the grant and, when
 * one is set, the Tenant's rate limit, so each says so.
 */
final class DocumentAiCards
{
    /** The routes Scramble infers that this writes out card by card. */
    private const CARD_ROUTES = ['cards/{card}', 'cards/batch'];

    /** Scramble's name for a 422, so every route's points at one response. */
    private const INVALID = '\\'.ValidationException::class;

    public function __construct(
        private readonly CardRegistry $registry,
        private readonly CardShapes $shapes,
    ) {}

    public function __invoke(OpenApi $openApi): void
    {
        $components = new Components;
        $errors = $this->errorResponses($openApi);
        $paths = [];
        $asks = [];
        $envelopes = [];

        foreach ($this->shapes->cards() as $id) {
            $card = $this->registry->get($id);
            $envelopes[$id->value] = $components->ref("card.{$id->value}", fn (): array => $this->envelope($card, $components));
            $asks[$id->value] = $components->ref("ask.{$id->value}", fn (): array => $this->ask($card, $components));
            $paths[] = Path::make("cards/{$id->value}")->addOperation($this->operation($card, $envelopes[$id->value], $errors));
        }

        $paths[] = Path::make('cards/batch')->addOperation($this->batch($asks, $envelopes, $errors));

        $components->ref('CardFilters', fn (): array => self::cardFilters());
        $components->ref('Channel', fn (): array => [
            'type' => 'string',
            'description' => 'One of the Tenant\'s channels. The document a grant reads lists them.',
        ]);
        $components->ref('OrderType', fn (): array => [
            'type' => 'string',
            'description' => 'One of the Tenant\'s order types. The document a grant reads lists them.',
        ]);
        $components->ref('Error', fn (): array => [
            'type' => 'object',
            'properties' => [
                'message' => ['type' => 'string'],
                'errors' => [
                    'type' => 'object',
                    'description' => 'For a 422: each bad parameter\'s messages, by its key; a message names the allowed values.',
                    'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
            ],
            'required' => ['message'],
        ]);

        foreach ($components->all() as $name => $schema) {
            $openApi->components->addSchema($name, self::schema($schema));
        }

        $inferred = array_values(array_filter(
            $openApi->paths,
            fn (Path $path): bool => ! in_array($path->path, self::CARD_ROUTES, true),
        ));

        foreach ($inferred as $path) {
            foreach ($path->operations as $operation) {
                $operation->addResponse($errors[401])->addResponse($errors[429]);
            }
        }

        $openApi->paths = [...$paths, ...$inferred];
        // Relative, so the document a grant reads points at the host it came from.
        $openApi->servers = [Server::make('/api/ai/v1')];
        $openApi->secure(SecurityScheme::http('bearer')->as('dataGrant')->setDescription(
            'The data grant Laravel hands the AI Engine with a Question or a Daily Brief: one Tenant, a few minutes.',
        ));
        $openApi->tags = [
            ...array_map(
                fn (Area $area): Tag => new Tag($area->value, self::AREAS[$area->value]),
                array_values(array_filter(Area::cases(), $this->areaHasCards(...))),
            ),
            new Tag('batch', 'Several cards at once, under one set of filters.'),
            ...$openApi->tags,
        ];
    }

    /**
     * The document as a grant reads it: the channels and order types it lists are the grant's Tenant's, and it
     * leaves out the cards the Tenant's plan lacks, so the model doesn't ask for them. A Tenant with no channels or
     * order types keeps plain strings, as an empty enum would allow nothing.
     *
     * @param  array<string, mixed>  $document  Scramble's, as an array
     * @param  list<string>  $channels
     * @param  list<string>  $orderTypes
     * @param  list<string>  $withoutCards  card ids the plan lacks
     * @return array<string, mixed>
     */
    public static function forTenant(array $document, array $channels, array $orderTypes, array $withoutCards = []): array
    {
        foreach (['Channel' => $channels, 'OrderType' => $orderTypes] as $schema => $values) {
            if ($values !== []) {
                $document['components']['schemas'][$schema]['enum'] = $values;
            }
        }

        return $withoutCards === [] ? $document : self::withoutCards($document, $withoutCards);
    }

    /**
     * The document without these cards: their paths, their entries in the batch, the area tags left with no card,
     * and every schema nothing points at any more.
     *
     * @param  array<string, mixed>  $document
     * @param  list<string>  $ids
     * @return array<string, mixed>
     */
    private static function withoutCards(array $document, array $ids): array
    {
        foreach ($ids as $id) {
            unset($document['paths']["/cards/{$id}"]);
        }

        $batch = $document['paths']['/cards/batch']['post'];
        $request = $batch['requestBody']['content']['application/json']['schema']['properties']['cards']['items'];
        $response = $batch['responses'][200]['content']['application/json']['schema']['properties']['cards']['items'];
        $batch['requestBody']['content']['application/json']['schema']['properties']['cards']['items'] = self::keyedWithout($request, $ids);
        $batch['responses'][200]['content']['application/json']['schema']['properties']['cards']['items'] = self::keyedWithout($response, $ids);
        $document['paths']['/cards/batch']['post'] = $batch;

        $tagged = [];
        foreach ($document['paths'] as $operations) {
            foreach ($operations as $operation) {
                foreach (is_array($operation) ? ($operation['tags'] ?? []) : [] as $tag) {
                    $tagged[$tag] = true;
                }
            }
        }
        $document['tags'] = array_values(array_filter($document['tags'] ?? [], fn (array $tag): bool => isset($tagged[$tag['name']])));

        $document['components']['schemas'] = array_intersect_key(
            $document['components']['schemas'],
            self::reachableSchemas($document),
        );

        return $document;
    }

    /**
     * A `oneOf` keyed by `card` without these cards.
     *
     * @param  array{oneOf: list<array{'$ref': string}>, discriminator: array{propertyName: string, mapping: array<string, string>}}  $keyed
     * @param  list<string>  $ids
     * @return array<string, mixed>
     */
    private static function keyedWithout(array $keyed, array $ids): array
    {
        $mapping = array_diff_key($keyed['discriminator']['mapping'], array_flip($ids));
        $keyed['discriminator']['mapping'] = $mapping;
        $keyed['oneOf'] = array_values(array_filter($keyed['oneOf'], fn (array $ref): bool => in_array($ref['$ref'], $mapping, true)));

        return $keyed;
    }

    /**
     * The schemas the document still points at, from outside the schemas and through them.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, true> by name
     */
    private static function reachableSchemas(array $document): array
    {
        $prefix = '#/components/schemas/';
        $refs = function (mixed $node) use ($prefix): array {
            $found = [];
            array_walk_recursive($node, function (mixed $value, string|int $key) use (&$found, $prefix): void {
                if ($key === '$ref' && is_string($value) && str_starts_with($value, $prefix)) {
                    $found[] = substr($value, strlen($prefix));
                }
            });

            return $found;
        };

        $schemas = $document['components']['schemas'];
        $outside = $document;
        unset($outside['components']['schemas']);
        $queue = $refs($outside);
        $reachable = [];

        while ($queue !== []) {
            $name = array_pop($queue);

            if (isset($reachable[$name]) || ! isset($schemas[$name])) {
                continue;
            }

            $reachable[$name] = true;
            array_push($queue, ...$refs($schemas[$name]));
        }

        return $reachable;
    }

    /**
     * @param  array{'$ref': string}  $envelope
     * @param  array<int, Reference>  $errors  by status
     */
    private function operation(CardDefinitionData $card, array $envelope, array $errors): Operation
    {
        $names = [...CardFilters::KEYS, ...CardParams::takenBy($card->kind, $this->shapes->for($card->id)->hasRows())];

        $operation = Operation::make('get')
            ->setOperationId(self::operationId($card))
            ->summary($card->title)
            ->description($this->describe($card))
            ->setTags([$card->area->value])
            ->addParameters(array_map(self::parameter(...), $names))
            ->addResponse(Response::make(200)
                ->setDescription("{$card->title}, in the card envelope.")
                ->setContent('application/json', self::schema($envelope)))
            ->addResponse($errors[401]);

        if ($card->area->needsCdp()) {
            $operation->addResponse($errors[403]);
        }

        return $operation->addResponse($errors[422])->addResponse($errors[429]);
    }

    /** The card envelope with this card's figures as `data`. */
    private function envelope(CardDefinitionData $card, Components $components): array
    {
        return [
            'type' => 'object',
            'description' => "{$card->title}: the card envelope.",
            'properties' => [
                'card' => ['const' => $card->id->value],
                'params' => $this->params($card, $components, applied: true),
                'filters' => ['$ref' => '#/components/schemas/CardFilters'],
                'data_through' => [
                    'type' => ['string', 'null'],
                    'description' => $card->coverage === Coverage::Watermark
                        ? 'The last Closed Day these figures run to (the Watermark), as a date; null before the first nightly build.'
                        : 'When the last Sync finished, as an ISO 8601 time; null before the first.',
                ],
                'data' => $this->shapes->for($card->id)->schema($components),
            ],
            'required' => ['card', 'params', 'filters', 'data_through', 'data'],
            'additionalProperties' => false,
        ];
    }

    /** One item of a batch: the card and its own parameters. */
    private function ask(CardDefinitionData $card, Components $components): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'card' => ['const' => $card->id->value],
                'params' => $this->params($card, $components, applied: false),
            ],
            'required' => ['card'],
            'additionalProperties' => false,
        ];
    }

    /**
     * The card's own parameters, one schema for each set a card can take:
     * as applied in its envelope (every one it takes, defaults filled in),
     * or as asked in a batch (any of them).
     *
     * @return array{'$ref': string}
     */
    private function params(CardDefinitionData $card, Components $components, bool $applied): array
    {
        $takes = CardParams::takenBy($card->kind, $this->shapes->for($card->id)->hasRows());
        $name = ($applied ? 'AppliedParams' : 'Params').implode('', array_map(ucfirst(...), $takes));

        return $components->ref($name, fn (): array => array_filter([
            'type' => 'object',
            'description' => match (true) {
                $takes === [] => 'This card takes no parameters of its own.',
                $applied => 'The card\'s own parameters, as applied.',
                default => 'The card\'s own parameters.',
            },
            'properties' => $takes === [] ? null : array_intersect_key(
                ['detail' => self::detailSchema(), 'limit' => self::limitSchema()],
                array_flip($takes),
            ),
            'required' => $applied && $takes !== [] ? $takes : null,
            'additionalProperties' => false,
        ], fn (mixed $value): bool => $value !== null));
    }

    /**
     * @param  array<string, array{'$ref': string}>  $asks
     * @param  array<string, array{'$ref': string}>  $envelopes
     * @param  array<int, Reference>  $errors  by status
     */
    private function batch(array $asks, array $envelopes, array $errors): Operation
    {
        $filters = [];

        foreach (CardFilters::KEYS as $name) {
            $parameter = self::parameters()[$name];
            $filters[$name] = ['description' => $parameter['description'], ...$parameter['schema']];
        }

        return Operation::make('post')
            ->setOperationId('cards_batch')
            ->summary('Several cards at once')
            ->description('Up to '.AiCards::MAX_BATCH.' cards under one set of filters, read together: cards over one service read it once. '
                .'Each card answers in its own envelope, in the order asked. A rate limit, when set, counts each card.')
            ->setTags(['batch'])
            ->addRequestBodyObject(RequestBodyObject::make()->required(true)->setContent('application/json', self::schema([
                'type' => 'object',
                'properties' => [
                    ...$filters,
                    'cards' => [
                        'type' => 'array',
                        'minItems' => 1,
                        'maxItems' => AiCards::MAX_BATCH,
                        'items' => self::keyedByCard($asks),
                    ],
                ],
                'required' => ['start_date', 'end_date', 'cards'],
                'additionalProperties' => false,
            ])))
            ->addResponse(Response::make(200)
                ->setDescription('Each card in its envelope, in the order asked.')
                ->setContent('application/json', self::schema([
                    'type' => 'object',
                    'properties' => ['cards' => ['type' => 'array', 'items' => self::keyedByCard($envelopes)]],
                    'required' => ['cards'],
                    'additionalProperties' => false,
                ])))
            ->addResponse($errors[401])
            ->addResponse($errors[403])
            ->addResponse($errors[404])
            ->addResponse($errors[422])
            ->addResponse($errors[429]);
    }

    /**
     * The error responses, in the document's components.
     *
     * @return array<int, Reference> by status
     */
    private function errorResponses(OpenApi $openApi): array
    {
        $add = fn (string $name, int $status, string $description): Reference => $openApi->components->add(
            new Reference('responses', $name, $openApi->components),
            Response::make($status)
                ->setDescription($description)
                ->setContent('application/json', self::schema(['$ref' => '#/components/schemas/Error'])),
        );

        return [
            401 => $add('Unauthenticated', 401, 'No live data grant: missing, made up, expired or revoked, all alike.'),
            403 => $add('NotInPlan', 403, 'A card the Tenant\'s plan lacks: Members and Rewards cards need the CDP. In a batch, one such card refuses the whole batch.'),
            404 => $add('NotFound', 404, 'No such card; the message names this document.'),
            422 => $add(self::INVALID, 422, 'A bad parameter: `errors` names it and its allowed values.'),
            429 => $add('TooManyRequests', 429, 'Only when a rate limit is set: the Tenant\'s cards a minute are used up; `Retry-After` says when to ask again.'),
        ];
    }

    /**
     * @param  array<string, array{'$ref': string}>  $refs  by card id
     * @return array<string, mixed>
     */
    private static function keyedByCard(array $refs): array
    {
        return [
            'oneOf' => array_values($refs),
            'discriminator' => [
                'propertyName' => 'card',
                'mapping' => array_map(fn (array $ref): string => $ref['$ref'], $refs),
            ],
        ];
    }

    private function describe(CardDefinitionData $card): string
    {
        $follows = array_map(fn (CardFilter $filter): string => self::FILTER_NAMES[$filter->value], array_filter(
            $card->filters,
            fn (CardFilter $filter): bool => isset(self::FILTER_NAMES[$filter->value]),
        ));
        $ignores = array_diff(array_values(self::FILTER_NAMES), $follows);

        return implode(' ', array_filter([
            $card->tooltip,
            $follows === [] ? 'Follows no filter.' : 'Follows '.self::sentence($follows).'.',
            $ignores === [] ? null : 'Answers without '.self::sentence($ignores).', listed in `filters.not_applied` when set.',
            $card->area->needsCdp()
                ? 'Needs the CDP: the document a grant without it reads leaves this card out, and reading it is a 403.'
                : null,
            $card->coverage === Coverage::Watermark
                ? 'Reads Closed Days only, to the Watermark.'
                : 'Reads to the last Sync, today\'s trading so far included.',
        ]));
    }

    private function areaHasCards(Area $area): bool
    {
        foreach ($this->shapes->cards() as $id) {
            if ($id->area() === $area) {
                return true;
            }
        }

        return false;
    }

    private static function operationId(CardDefinitionData $card): string
    {
        return str_replace(['.', '-'], '_', $card->id->value);
    }

    /** @param list<string> $words */
    private static function sentence(array $words): string
    {
        $words = array_values($words);
        $last = array_pop($words);

        return $words === [] ? $last : implode(', ', $words).' and '.$last;
    }

    /** @param array<string, mixed> $schema */
    private static function schema(array $schema): Schema
    {
        return Schema::fromType(new JsonSchemaType($schema));
    }

    private static function parameter(string $name): Parameter
    {
        $definition = self::parameters()[$name];
        $parameter = Parameter::make($name, 'query')
            ->required($definition['required'])
            ->description($definition['description'])
            ->setSchema(self::schema($definition['schema']));

        return $definition['list'] ? $parameter->setStyle('form')->setExplode(false) : $parameter;
    }

    /** @return array<string, array{required: bool, description: string, schema: array<string, mixed>, list: bool}> */
    private static function parameters(): array
    {
        $list = fn (string $description, array $item): array => [
            'required' => false,
            'description' => $description,
            'schema' => ['type' => 'array', 'items' => $item, 'uniqueItems' => true],
            'list' => true,
        ];
        $one = fn (bool $required, string $description, array $schema): array => [
            'required' => $required,
            'description' => $description,
            'schema' => $schema,
            'list' => false,
        ];

        return [
            'start_date' => $one(true, 'The period\'s first business day.', ['type' => 'string', 'format' => 'date']),
            'end_date' => $one(
                true,
                'The period\'s last business day, on or after start_date. Today is the business day still trading.',
                ['type' => 'string', 'format' => 'date'],
            ),
            'compare_start_date' => $one(
                false,
                'The first business day of the dates the period is compared with. Send it with compare_end_date, or neither: '
                    .'with neither, the comparison is the period just before, matched by weekday (the year before where the period is '
                    .'a whole year or year to date). The dates used are in `filters.applied.compare_period`.',
                ['type' => 'string', 'format' => 'date'],
            ),
            'compare_end_date' => $one(
                false,
                'The last business day of the dates the period is compared with, on or after compare_start_date.',
                ['type' => 'string', 'format' => 'date'],
            ),
            'outlet_tokens' => $list(
                'Only these outlets, by Mask Token, comma-separated. None: every outlet.',
                ['type' => 'string', 'pattern' => MaskToken::pattern(EntityKind::Outlet)],
            ),
            'channels' => $list('Only these channels, comma-separated. None: every channel.', ['$ref' => '#/components/schemas/Channel']),
            'order_types' => $list('Only these order types, comma-separated. None: every order type.', ['$ref' => '#/components/schemas/OrderType']),
            'detail' => $one(false, '`summary` leaves the figure\'s series out; `series` puts them in.', self::detailSchema()),
            'limit' => $one(false, 'A table\'s rows at most; each table says how many it left out.', self::limitSchema()),
        ];
    }

    private static function detailSchema(): array
    {
        return ['type' => 'string', 'enum' => CardParams::DETAILS, 'default' => 'summary'];
    }

    private static function limitSchema(): array
    {
        return ['type' => 'integer', 'minimum' => 1, 'maximum' => CardParams::MAX_LIMIT, 'default' => CardParams::DEFAULT_LIMIT];
    }

    /** @return array<string, mixed> */
    private static function cardFilters(): array
    {
        $range = [
            'type' => 'object',
            'properties' => ['start' => ['type' => 'string', 'format' => 'date'], 'end' => ['type' => 'string', 'format' => 'date']],
            'required' => ['start', 'end'],
            'additionalProperties' => false,
        ];
        $list = fn (array $item): array => ['type' => 'array', 'items' => $item];

        return [
            'type' => 'object',
            'description' => 'The filters the card was read under.',
            'properties' => [
                'applied' => [
                    'type' => 'object',
                    'description' => 'The filters the card applied, in the AI Engine\'s AnswerFilters shape: the period and its comparison, and the lists that were set.',
                    'properties' => [
                        'period' => $range,
                        'compare_period' => $range,
                        'outlet_tokens' => $list(['type' => 'string', 'pattern' => MaskToken::pattern(EntityKind::Outlet)]),
                        'channels' => $list(['$ref' => '#/components/schemas/Channel']),
                        'order_types' => $list(['$ref' => '#/components/schemas/OrderType']),
                    ],
                    'additionalProperties' => false,
                ],
                'not_applied' => [
                    'type' => 'array',
                    'description' => 'The filters set that this card can\'t apply: its figures are without them. Never say a filter here applied.',
                    'items' => ['type' => 'string', 'enum' => ['period', 'outlet_tokens', 'channels', 'order_types']],
                ],
            ],
            'required' => ['applied', 'not_applied'],
            'additionalProperties' => false,
        ];
    }

    private const FILTER_NAMES = [
        'period' => 'the period',
        'outlets' => 'outlets',
        'channels' => 'channels',
        'orderTypes' => 'order types',
    ];

    private const AREAS = [
        'today' => 'Today: the day\'s trading so far.',
        'sales' => 'Sales: net sales, gross profit, orders, average order value, and the channel, order type, daypart and payment method mixes.',
        'operations' => 'Operations: prep, serve and delivery times, and the fulfilment, cancellation and refund rates.',
        'outlets' => 'Outlets: growth, ranking, new outlets and each outlet\'s figures.',
        'menu' => 'Menu: food cost, selling price, units, the top items and Menu Engineering.',
        'members' => 'Members: active, new, retained and at-risk members (customer data platform).',
        'rewards' => 'Loyalty: members\' share of sales, their order value, reward cost and points outstanding.',
    ];
}
