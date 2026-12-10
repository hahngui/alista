<?php
declare(strict_types=1);

namespace App\Services\Ai;

interface AiProvider
{
    public function name(): string;

    public function model(): string;

    public function configured(): bool;

    /** Uma tentativa, sem repetição interna. Lança AiFailed. */
    public function run(AiRequest $request, float $timeoutSeconds): AiResult;
}
