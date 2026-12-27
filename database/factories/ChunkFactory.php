<?php

namespace Database\Factories;

use App\Models\Chunk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Chunk>
 */
class ChunkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'position' => 0,
            'heading' => fake()->sentence(3),
            'content' => fake()->paragraph(),
            'token_count' => 50,
        ];
    }
}
