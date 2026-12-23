<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Assignment 8 checks: secrets, backups, static content, file handling, authorization policies.
 */
class FileSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $file) {
            File::delete($file);
        }
        parent::tearDown();
    }

    private function recipeFor(User $u, string $image = 'a.jpg'): Recipe
    {
        return Recipe::create([
            'user_id' => $u->id, 'name' => 'R', 'ingredients' => 'i', 'cooking_time' => 10,
            'cuisine_type' => 'c', 'instructions' => 'x', 'difficulty' => 'Easy', 'image_path' => $image,
        ]);
    }

    private function uploadsFile(string $name): string
    {
        $dir = storage_path('framework/testing/uploads/recipes');
        File::ensureDirectoryExists($dir);
        $path = $dir . '/' . $name;
        file_put_contents($path, 'test image');
        $this->cleanup[] = $path;
        return $path;
    }

    // ---- Phase 1 ----------------------------------------------------------------

    public function test_html_comments_are_not_sent_to_the_browser(): void
    {
        foreach (['/', '/login', '/register'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('<!--', false);
        }
    }

    public function test_no_backup_or_temp_files_in_web_root(): void
    {
        $bad = '/\.(bak|backup|old|orig|save|swp|swo|tmp|zip|tar|gz|tgz|rar|7z|dump|sql|sqlite3?|log|env)$|~$/i';
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(public_path(), \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match($bad, $f->getFilename())) {
                $found[] = $f->getPathname();
            }
        }
        $this->assertSame([], $found, 'Backup/temp files found in public/');
    }

    public function test_seeded_users_do_not_get_a_hardcoded_password(): void
    {
        config(['app.seed_password' => null]);
        $user = User::factory()->create();
        $this->assertFalse(Hash::check('abc123', $user->password));
    }

    public function test_database_credentials_come_from_env_not_code(): void
    {
        $src = file_get_contents(base_path('config/database.php'));
        $this->assertStringContainsString("env('DB_PASSWORD'", $src);
        $this->assertStringNotContainsString("'password' => 'abc", $src);
    }

    // ---- Phase 2 ----------------------------------------------------------------

    public function test_only_owner_can_delete_recipe_and_image_is_removed(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $file = $this->uploadsFile('test_owner_delete.jpg');
        $recipe = $this->recipeFor($owner, 'test_owner_delete.jpg');

        $this->actingAs($other);
        $this->delete("/recipe/{$recipe->id}", $this->actionToken('recipe.delete', $recipe->id))->assertForbidden();
        $this->assertFileExists($file);
        $this->assertDatabaseHas('recipes', ['id' => $recipe->id]);

        $this->actingAs($owner);
        $this->delete("/recipe/{$recipe->id}", $this->actionToken('recipe.delete', $recipe->id))->assertRedirect();
        $this->assertFileDoesNotExist($file);
        $this->assertDatabaseMissing('recipes', ['id' => $recipe->id]);
    }

    public function test_non_owner_cannot_update_recipe_or_profile(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $cat = Category::create(['name' => 'c']);
        $recipe = $this->recipeFor($b);

        $this->actingAs($a)->put("/recipe/{$recipe->id}", [
            'name' => 'hacked', 'ingredients' => 'rice', 'cooking_time' => 5, 'cuisine_type' => 'Malaysian',
            'instructions' => 'cook it slowly', 'difficulty' => 'Easy', 'categories' => [$cat->id],
        ])->assertForbidden();
        $this->assertDatabaseMissing('recipes', ['name' => 'hacked']);

        $this->actingAs($a)->post("/profile/update/{$b->id}", ['name' => 'hacked', 'email' => 'h@x.com'])->assertForbidden();
        $this->assertDatabaseMissing('users', ['name' => 'hacked']);
    }

    public function test_dot_dot_slash_in_stored_image_name_cannot_delete_outside_upload_folder(): void
    {
        $owner = User::factory()->create();
        $outside = public_path('outside_sentinel_test.txt');
        file_put_contents($outside, 'keep me');
        $this->cleanup[] = $outside;
        $recipe = $this->recipeFor($owner, '../outside_sentinel_test.txt');

        $this->actingAs($owner);
        $this->delete("/recipe/{$recipe->id}", $this->actionToken('recipe.delete', $recipe->id));
        $this->assertFileExists($outside);
    }

    public function test_uploaded_file_name_is_generated_by_the_server(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $cat = Category::create(['name' => 'c']);

        $this->actingAs($user)->post('/recipe', [
            'name' => 'Nasi', 'ingredients' => 'rice', 'cooking_time' => 5, 'cuisine_type' => 'Malaysian',
            'instructions' => 'cook it slowly', 'difficulty' => 'Easy', 'categories' => [$cat->id],
            'image' => UploadedFile::fake()->createWithContent('evil.png', base64_decode(self::PNG_1X1)),
        ])->assertRedirect();

        $recipe = Recipe::latest('id')->first();
        $this->cleanup[] = storage_path('framework/testing/uploads/recipes/' . $recipe->image_path);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $recipe->image_path);
        $this->assertStringNotContainsString('evil', $recipe->image_path);
        $this->assertFileExists(storage_path('framework/testing/uploads/recipes/' . $recipe->image_path));
    }

    public function test_script_files_cannot_be_uploaded_as_recipe_image(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $cat = Category::create(['name' => 'c']);

        $this->actingAs($user)->post('/recipe', [
            'name' => 'Nasi', 'ingredients' => 'rice', 'cooking_time' => 5, 'cuisine_type' => 'Malaysian',
            'instructions' => 'cook it slowly', 'difficulty' => 'Easy', 'categories' => [$cat->id],
            'image' => UploadedFile::fake()->create('shell.php', 5, 'application/x-php'),
        ])->assertSessionHasErrors('image');
        $this->assertDatabaseCount('recipes', 0);
    }

    public function test_unknown_category_ids_are_rejected_on_update(): void
    {
        $owner = User::factory()->create();
        $recipe = $this->recipeFor($owner);

        $this->actingAs($owner)->put("/recipe/{$recipe->id}", [
            'name' => 'Nasi', 'ingredients' => 'rice', 'cooking_time' => 5, 'cuisine_type' => 'Malaysian',
            'instructions' => 'cook it slowly', 'difficulty' => 'Easy', 'categories' => [9999],
        ])->assertSessionHasErrors('categories.0');
    }
}
