<?php

namespace App\Services\Dashboard\Mart;

use Illuminate\Database\Eloquent\Model;

final readonly class MartDescriptor
{
    /**
     * @param  class-string<Model>  $model
     */
    public function __construct(
        public string $model,
        public Grain $grain,
        public bool $hasOutlet,
        public bool $hasChannel,
        public bool $hasOrderType,
    ) {}
}
