<?php

namespace Tests\Feature;

use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // no compiled assets needed to test controllers
    }

    private function recipeFor(User $u): Recipe
    {
        return Recipe::create([
            'user_id' => $u->id, 'name' => 'R', 'ingredients' => 'i', 'cooking_time' => 10,
            'cuisine_type' => 'c', 'instructions' => 'x', 'difficulty' => 'Easy', 'image_path' => 'a.jpg',
        ]);
    }

    public function test_sql_injection_payloads_in_search_do_not_error_or_bypass(): void
    {
        $this->recipeFor(User::factory()->create());
        foreach (["'", "' OR '1'='1' --", "1; DROP TABLE recipes; --"] as $p) {
            $this->post('/search', ['ingredients' => $p])->assertStatus(200)->assertSee('No recipes found');
            $this->post('/search', ['cuisine_type' => $p])->assertSessionHasErrors('cuisine_type');
        }
        $this->post('/search', ['category' => '1 OR 1=1'])->assertSessionHasErrors('category');
        $this->assertDatabaseCount('recipes', 1);
    }

    public function test_login_sql_injection_bypass_fails(): void
    {
        User::factory()->create(['email' => 'a@b.com']);
        $this->post('/login', ['email' => "' OR '1'='1' --", 'password' => "' OR '1'='1' --"]);
        $this->assertGuest();
    }

    public function test_non_numeric_id_is_404(): void
    {
        $this->get('/recipe/1 OR 1=1')->assertNotFound();
        $this->get('/profile/abc')->assertNotFound();
    }

    public function test_idor_edit_forms_and_password_change_blocked(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $recipeB = $this->recipeFor($b);

        $this->actingAs($a);
        $this->get("/profile/edit/{$b->id}")->assertForbidden();
        $this->get("/recipe/form/{$recipeB->id}")->assertForbidden();
        $this->post("/profile/updateprofilePrivacy/{$b->id}", ['old' => 'password', 'new' => 'newpassword1'] + $this->actionToken('password.change', $b->id))->assertForbidden();
        $this->get("/profile/edit/{$a->id}")->assertOk();
    }

    public function test_favorite_uses_session_user_not_posted_user_id(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $r = $this->recipeFor($b);

        $this->actingAs($a)->post('/favorite', ['user_id' => $b->id, 'recipe_id' => $r->id]);
        $this->assertDatabaseHas('favorite_recipes', ['user_id' => $a->id, 'recipe_id' => $r->id]);
        $this->assertDatabaseMissing('favorite_recipes', ['user_id' => $b->id]);
    }

    public function test_review_and_rating_reject_unknown_recipe(): void
    {
        $a = User::factory()->create();
        $this->actingAs($a)->post('/review', ['review_text' => 'nice', 'recipe_id' => 9999])->assertSessionHasErrors('recipe_id');
        $this->actingAs($a)->post('/rated', ['rating' => 5, 'recipe_id' => 9999])->assertSessionHasErrors('recipe_id');
    }

    public function test_mailing_route_removed(): void
    {
        $this->get('/mailing')->assertNotFound();
    }

    public function test_errors_are_generic(): void
    {
        $this->get('/does-not-exist')->assertNotFound()->assertDontSee('Stack trace')->assertSee('Page not found');
    }
}
