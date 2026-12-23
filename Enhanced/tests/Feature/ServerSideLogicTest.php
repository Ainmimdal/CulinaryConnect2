<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Assignment 8, Phase 3: limits that exist in the HTML form (required, min, max, hidden fields,
 * hidden buttons) must also be enforced on the server, because a user can edit the HTML or send
 * the request without using the form at all.
 */
class ServerSideLogicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function recipeFor(User $u): Recipe
    {
        return Recipe::create([
            'user_id' => $u->id, 'name' => 'R', 'ingredients' => 'i', 'cooking_time' => 10,
            'cuisine_type' => 'c', 'instructions' => 'x', 'difficulty' => 'Easy', 'image_path' => 'a.jpg',
        ]);
    }

    public function test_rating_limits_from_the_form_are_enforced_by_the_server(): void
    {
        $user = User::factory()->create();
        $recipe = $this->recipeFor(User::factory()->create());

        foreach ([0, 101, 1000, -5, 'abc', '5; DROP TABLE recipes'] as $bad) {
            $this->actingAs($user)->post('/rated', ['rating' => $bad, 'recipe_id' => $recipe->id])
                ->assertSessionHasErrors('rating');
        }
        $this->assertDatabaseCount('recipe_ratings', 0);
    }

    public function test_recipe_form_rules_are_enforced_by_the_server(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $cat = Category::create(['name' => 'c']);
        $ok = ['name' => 'Nasi', 'ingredients' => 'rice', 'cooking_time' => 5, 'cuisine_type' => 'Malaysian',
            'instructions' => 'cook it slowly', 'difficulty' => 'Easy', 'categories' => [$cat->id]];

        $this->actingAs($user)->post('/recipe', array_merge($ok, ['cooking_time' => -5]))->assertSessionHasErrors('cooking_time');
        $this->actingAs($user)->post('/recipe', array_merge($ok, ['difficulty' => 'Impossible']))->assertSessionHasErrors('difficulty');
        $this->actingAs($user)->post('/recipe', array_merge($ok, ['categories' => []]))->assertSessionHasErrors('categories');
        $this->actingAs($user)->post('/recipe', array_merge($ok, ['name' => '']))->assertSessionHasErrors('name');
        $this->assertDatabaseCount('recipes', 0);
    }

    public function test_hiding_the_edit_and_delete_buttons_is_not_the_security_control(): void
    {
        // The profile page only shows Edit/Delete for the owner, but a user can still send the request by hand.
        $a = User::factory()->create();
        $b = User::factory()->create();
        $recipe = $this->recipeFor($b);

        $this->actingAs($a)->get("/recipe/form/{$recipe->id}")->assertForbidden();
        $this->actingAs($a)->delete("/recipe/{$recipe->id}", $this->actionToken('recipe.delete', $recipe->id))->assertForbidden();
        $this->assertDatabaseHas('recipes', ['id' => $recipe->id]);
    }

    public function test_user_id_cannot_be_set_from_the_browser(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $recipe = $this->recipeFor($b);

        // Posting a review: the author always comes from the login session, not from the request.
        $this->actingAs($a)->post('/review', ['review_text' => 'nice', 'recipe_id' => $recipe->id, 'user_id' => $b->id]);
        $this->assertDatabaseHas('recipe_reviews', ['user_id' => $a->id]);
        $this->assertDatabaseMissing('recipe_reviews', ['user_id' => $b->id]);

        // Same for new recipes.
        $this->assertSame($b->id, $recipe->user_id);
    }

    public function test_pages_that_change_data_need_login(): void
    {
        $this->post('/recipe', [])->assertRedirect('/login');
        $this->post('/favorite', [])->assertRedirect('/login');
        $this->post('/rated', [])->assertRedirect('/login');
        $this->post('/review', [])->assertRedirect('/login');
    }
}
