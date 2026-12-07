<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserPost>
 */
class UserPostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'seed_id' => null,
            'title' => fake()->sentence(),
            'body' => fake()->paragraph(),
            'tags' => fake()->randomElements(['history', 'american', 'crime', 'fiction', 'love', 'english', 'magical'], 2),
            'reactions' => [
                'likes' => fake()->numberBetween(0, 500),
                'dislikes' => fake()->numberBetween(0, 50),
            ],
            'views' => fake()->numberBetween(0, 1000),
            'post_user_id' => fake()->numberBetween(1, 10),
        ];
    }
}
