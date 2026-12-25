<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Recipe;
use App\Models\Review;
use App\Models\User;
use App\Rules\SafeText;
use App\Rules\StrongPassword;
use App\Security\ActionToken;
use App\Security\AuditLog;
use App\Security\ImageInspector;
use App\Security\MetadataStripper;
use App\Security\PictureStore;
use App\Security\QueryFirewall;
use App\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Group project: tests for the security features that we wrote ourselves. */
class CustomSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = 'Kuali-Besar-77';
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role = 'member', array $more = []): User
    {
        $user = User::factory()->create(['password' => Hash::make(self::GOOD)] + $more);
        $user->role = $role;
        $user->save();
        return $user;
    }

    private function recipe(User $user): Recipe
    {
        return Recipe::create(['user_id' => $user->id, 'name' => 'Laksa', 'ingredients' => 'noodles', 'cooking_time' => 45,
            'cuisine_type' => 'Malaysian', 'instructions' => 'cook it well', 'difficulty' => 'Easy', 'image_path' => 'a.jpg']);
    }

    // ---- input validation ----

    public function test_safe_text(): void
    {
        $check = fn ($text) => Validator::make(['t' => $text], ['t' => [new SafeText(1, 200, true)]])->passes();
        foreach (['Cook < 30 minutes & stir', "line 1\nline 2", 'Crème brûlée 100%', '1 < 2 > 0', 'نسي ليمق'] as $fine) {
            $this->assertTrue($check($fine), $fine);
        }
        foreach (['<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '&lt;script&gt;', '&amp;lt;b&amp;gt;', 'javascript:alert(1)',
            "a\u{202E}b", "a\0b", "a\u{200B}b", "\xff\xfe", ['array']] as $bad) {
            $this->assertFalse($check($bad), json_encode($bad, JSON_INVALID_UTF8_SUBSTITUTE));
        }
    }

    public function test_password_policy(): void
    {
        $rule = new StrongPassword(['Siti Aminah', 'chef.siti@mail.com']);
        foreach ([self::GOOD, 'correct-Horse-battery9'] as $fine) {
            $this->assertSame([], $rule->problems($fine), $fine);
        }
        foreach (['Short1!', 'alllowercaseletters', 'P@ssw0rd2024!', 'Xy-aaaa-Xy-99', 'Ab-1234-xyzQ!', 'Aminah-Rocks-88', 'Am1nah-Rocks-88', str_repeat('aB3$', 20)] as $bad) {
            $this->assertNotSame([], $rule->problems($bad), $bad);
        }
    }

    public function test_register_rejects_weak_password_and_ignores_role(): void
    {
        $form = ['name' => "Nur'Ain a/p Lim", 'email' => 'New@Mail.com', 'role' => 'admin'];
        $this->post('/register', $form + ['password' => 'password123', 'password_confirmation' => 'password123'])->assertSessionHasErrors('password');
        $this->post('/register', $form + ['password' => self::GOOD, 'password_confirmation' => self::GOOD])->assertRedirect('/');
        $this->assertDatabaseHas('users', ['email' => 'new@mail.com', 'role' => 'member']);
        $this->get('/profile')->assertOk();
    }

    public function test_unexpected_field_is_refused_and_logged(): void
    {
        $this->post('/search', ['level' => 'easy', 'is_admin' => 1])->assertSessionHasErrors('form');
        $this->assertDatabaseHas('security_logs', ['event' => 'input.unexpected_field']);
    }

    public function test_search_filters_work(): void
    {
        $this->recipe($this->user());
        $this->post('/search', ['cooking_time' => '30_to_60', 'level' => 'easy', 'cuisine_type' => 'Malaysian', 'ingredients' => 'nood', 'category' => ''])
            ->assertOk()->assertSee('Laksa');
        $this->post('/search', ['cooking_time' => '60'])->assertOk()->assertDontSee('Laksa');
        $this->post('/search', ['cooking_time' => '90'])->assertSessionHasErrors('cooking_time');
    }

    // ---- authentication ----

    public function test_account_is_locked_and_unlocked(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors(['email' => 'The email or password is not correct.']);
        }
        $this->post('/login', ['email' => strtoupper($user->email), 'password' => self::GOOD]);
        $this->assertGuest();
        $this->assertDatabaseHas('security_logs', ['event' => 'login.locked']);
        $this->travel(61)->seconds();
        $this->post('/login', ['email' => strtoupper($user->email), 'password' => self::GOOD]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_email_looks_the_same_as_a_wrong_password(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => 'nobody@mail.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        $this->assertStringContainsString('Too many', session('errors')->first('email'));

        $answers = [];
        foreach (['nobody@mail.com', $this->user()->email] as $email) {
            $this->post('/password/email', ['email' => $email]);
            $answers[] = session('status');
        }
        $this->assertNotNull($answers[0]);
        $this->assertSame($answers[0], $answers[1]);
    }

    public function test_totp_matches_the_official_test_values(): void
    {
        // RFC 6238 appendix B, key "12345678901234567890", last 6 digits
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->assertSame($code, Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', intdiv($time, 30)));
        }
    }

    public function test_two_factor_login(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/two-factor')->assertOk();
        $secret = session('two_factor_new');
        $now = fn () => Totp::code($secret, Totp::currentStep());
        $this->post('/two-factor', ['code' => '000000', 'current_password' => self::GOOD])->assertSessionHasErrors('code');
        $this->post('/two-factor', ['code' => $now(), 'current_password' => self::GOOD])->assertRedirect('/two-factor');
        $recovery = session('recovery_codes')[0];
        $this->assertStringNotContainsString($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->post('/logout');

        $login = fn () => $this->post('/login', ['email' => $user->email, 'password' => self::GOOD])->assertRedirect('/login/code');
        $login();
        $this->assertGuest();
        $this->get('/profile')->assertRedirect('/login');
        // the code that turned it on was already used
        $this->post('/login/code', ['code' => $now()])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travel(60)->seconds();
        $this->post('/login/code', ['code' => $now()])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');

        $login();
        $this->post('/login/code', ['code' => $recovery])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');
        $login();
        $this->post('/login/code', ['code' => $recovery])->assertSessionHasErrors('code');
        $this->assertGuest();
        for ($i = 0; $i < 4; $i++) {
            $response = $this->post('/login/code', ['code' => '111111']);
        }
        $response->assertRedirect('/login');
        $this->get('/login/code')->assertRedirect('/login');
    }

    public function test_session_ends_when_idle_too_old_or_in_another_browser(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/profile')->assertOk();
        $this->travel(901)->seconds();
        $this->get('/profile')->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($user)->get('/profile', ['User-Agent' => 'stolen cookie'])->assertRedirect('/login');
        $this->assertGuest();

        $this->get('/'); // back to the normal browser
        $this->actingAs($user);
        for ($i = 0; $i < 36; $i++) { // 800 x 36 = 28800 seconds, always active
            $this->travel(800)->seconds();
            $this->get('/profile')->assertOk();
        }
        $this->travel(800)->seconds();
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_password_change_ends_other_sessions_and_blocks_old_passwords(): void
    {
        $user = $this->user();
        $send = function ($old, $new, bool $token = true) use ($user) {
            $form = ['old' => $old, 'new' => $new, 'new_confirmation' => $new];
            return $this->post("/profile/updateprofilePrivacy/$user->id", $form + ($token ? $this->actionToken('password.change', $user->id) : []));
        };
        $this->actingAs($user);
        $send(self::GOOD, 'Periuk-Tanah-55', false)->assertStatus(419);
        $send(self::GOOD, self::GOOD)->assertSessionHasErrors('new');
        $send('wrong', 'Periuk-Tanah-55')->assertSessionHasErrors('old');
        $send(self::GOOD, 'Periuk-Tanah-55')->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Periuk-Tanah-55', $user->fresh()->password));
        auth()->setUser($user->fresh()); // a new request loads the user again
        $this->get('/profile')->assertOk();

        session(['guard.version' => 1]); // what another browser still has
        session()->save();
        $this->get('/profile')->assertRedirect('/login');
    }

    public function test_password_reset(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);
        $form = fn ($new) => ['token' => $token, 'email' => $user->email, 'password' => $new, 'password_confirmation' => $new];
        $this->post('/password/reset', $form(self::GOOD))->assertSessionHasErrors('password');
        $this->post('/password/reset', $form('Periuk-Tanah-55'))->assertRedirect('/login');
        $this->assertGuest();
        $this->assertTrue(Hash::check('Periuk-Tanah-55', $user->fresh()->password));
        $this->assertSame(2, $user->fresh()->session_version);
    }

    public function test_email_change_needs_password(): void
    {
        $user = $this->user('member', ['name' => 'Siti']);
        $form = ['name' => 'Siti', 'email' => 'x@y.com'];
        $this->actingAs($user)->post("/profile/update/$user->id", $form)->assertSessionHasErrors('current_password');
        $this->post("/profile/update/$user->id", $form + ['current_password' => self::GOOD])->assertSessionHasNoErrors();
        $this->assertSame('x@y.com', $user->fresh()->email);
    }

    // ---- authorization ----

    public function test_roles(): void
    {
        $pages = ['/dashboard' => ['admin'], '/admin/users' => ['admin'], '/admin/log' => ['admin'], '/category' => ['admin', 'moderator']];
        foreach (['member', 'moderator', 'admin', 'unknown'] as $role) {
            $user = $this->user($role);
            foreach ($pages as $page => $allowed) {
                $this->actingAs($user)->get($page)->assertStatus(in_array($role, $allowed) ? 200 : 403);
            }
        }
        $this->assertDatabaseHas('security_logs', ['event' => 'access.denied']);
    }

    public function test_admin_changes_role_and_suspends(): void
    {
        [$admin, $user] = [$this->user('admin'), $this->user()];
        $send = fn ($id, $data) => $this->put("/admin/users/$id", $data + $this->actionToken('user.update', $id));
        $this->actingAs($admin);
        $send($user->id, ['role' => 'moderator', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $send($user->id, ['role' => 'king', 'current_password' => self::GOOD])->assertSessionHasErrors('role');
        $send($admin->id, ['role' => 'member', 'current_password' => self::GOOD])->assertForbidden();
        $send($user->id, ['role' => 'moderator', 'suspended' => 1, 'current_password' => self::GOOD])->assertRedirect('/admin/users');
        $this->assertSame('moderator', $user->fresh()->role);
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => self::GOOD])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($user->fresh())->get('/profile')->assertRedirect('/login'); // an open session ends too
    }

    public function test_review_delete_and_private_email(): void
    {
        [$author, $other, $moderator] = [$this->user(), $this->user(), $this->user('moderator')];
        $recipe = $this->recipe($author);
        foreach ([[$other, 403], [$author, 302], [$moderator, 302]] as [$who, $status]) {
            $review = Review::create(['review_text' => 'nice', 'recipe_id' => $recipe->id, 'user_id' => $author->id]);
            $this->actingAs($who)->delete("/review/$review->id", $this->actionToken('review.delete', $review->id))->assertStatus($status);
        }
        $this->actingAs($other)->get("/profile/$author->id")->assertOk()->assertDontSee($author->email);
        $this->actingAs($author)->get("/profile/$author->id")->assertSee($author->email);
    }

    // ---- XSS and CSRF ----

    public function test_csp_nonce_is_new_every_time_and_pages_have_no_inline_code(): void
    {
        $recipe = $this->recipe($user = $this->user('admin'));
        $seen = [];
        $this->actingAs($user);
        foreach (['/', '/dashboard', "/review/$recipe->id", "/recipe/form/$recipe->id", '/profile', "/recipe/$recipe->id", '/rated', "/rated/$recipe->id",
            '/admin/users', '/admin/log', '/two-factor', "/profile/edit/$user->id"] as $page) {
            $response = $this->get($page)->assertOk();
            $policy = $response->headers->get('Content-Security-Policy');
            $this->assertSame(1, preg_match("/script-src 'self' 'nonce-([a-f0-9]{32})'/", $policy, $m));
            $this->assertStringNotContainsString('unsafe', $policy);
            $seen[] = $m[1];
            $this->assertDoesNotMatchRegularExpression('/\son\w+\s*=|\sstyle\s*=|<style>|<script>/i', $response->content(), $page);
        }
        $this->assertSame($seen, array_unique($seen));
    }

    public function test_requests_from_other_sites_are_refused(): void
    {
        $recipe = $this->recipe($user = $this->user());
        $this->actingAs($user);
        foreach ([['Origin' => 'http://evil.test'], ['Origin' => 'null'], ['Origin' => 'http://localhost.evil.test'], ['Origin' => 'http://localhost:81'],
            ['Sec-Fetch-Site' => 'cross-site'], ['Sec-Fetch-Site' => 'same-site']] as $headers) {
            $this->post('/favorite', ['recipe_id' => $recipe->id], $headers)->assertForbidden();
        }
        unset($this->defaultHeaders['Origin']);
        $this->post('/favorite', ['recipe_id' => $recipe->id])->assertForbidden();
        $this->post('/favorite', ['recipe_id' => $recipe->id], ['Referer' => 'http://localhost/recipe/1'])->assertRedirect();
        $this->assertDatabaseCount('favorite_recipes', 1);
    }

    public function test_action_token_is_for_one_record_one_time(): void
    {
        $user = $this->user();
        [$a, $b] = [$this->recipe($user), $this->recipe($user)];
        $this->actingAs($user);
        $token = $this->actionToken('recipe.delete', $a->id);
        $this->delete("/recipe/$a->id")->assertStatus(419);
        $this->delete("/recipe/$b->id", $token)->assertStatus(419);
        $this->delete("/recipe/$a->id", $token)->assertRedirect('/profile');
        $this->assertFalse(ActionToken::consume($token['action_token'], 'recipe.delete', $a->id));

        $late = ActionToken::make('recipe.delete', $b->id);
        $this->travel(901)->seconds();
        $this->assertFalse(ActionToken::consume($late, 'recipe.delete', $b->id));
        $this->assertTrue(ActionToken::consume(ActionToken::make('recipe.delete', $b->id), 'recipe.delete', $b->id));
    }

    // ---- database ----

    public function test_query_firewall(): void
    {
        foreach (["select * from users where name = '' or '1'='1'", 'select * from users; drop table users', 'drop table users', 'alter table users add x int',
            "select * from users where name = 'x' union select * from sessions", 'select * from users where id = 1 or 1=1', "select * from users where name = 'a' -- '",
            'select name from sqlite_master', 'pragma table_info(users)'] as $bad) {
            $this->assertNotNull(QueryFirewall::problem($bad), $bad);
        }
        foreach (['select * from "users" where "id" = ? or "name" = ?', 'update "users" set "name" = ?', "select * from recipes where name = 'Union -- soup; it''s good'"] as $fine) {
            $this->assertNull(QueryFirewall::problem($fine), $fine);
        }
        // An unsafe query that somebody could add by mistake
        Route::middleware('web')->get('/unsafe', fn () => DB::select("select * from users where name = '" . request('q') . "'"));
        $this->get('/unsafe?q=ali')->assertOk();
        $this->get('/unsafe?q=' . urlencode("' or '1'='1"))->assertStatus(500)->assertDontSee('select');
        $this->assertDatabaseHas('security_logs', ['event' => 'sql.blocked']);
    }

    public function test_security_log_cannot_be_changed_quietly(): void
    {
        foreach (range(1, 4) as $i) {
            AuditLog::record('test', ['n' => $i]);
        }
        $this->assertNull(AuditLog::firstBrokenRow());
        foreach (['update security_logs set ip = 1', 'delete from security_logs'] as $sql) {
            try {
                DB::statement($sql);
                $this->fail('The database allowed it');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('append only', $e->getMessage());
            }
        }
        DB::unprepared('drop trigger security_logs_no_update');
        $second = DB::table('security_logs')->orderBy('id')->skip(1)->value('id');
        DB::table('security_logs')->where('id', $second)->update(['details' => '{"n":9}']);
        $this->assertSame((int) $second, AuditLog::firstBrokenRow());
    }

    // ---- files ----

    public function test_fake_images_are_refused(): void
    {
        $png = base64_decode(self::PNG);
        $file = fn ($name, $content) => UploadedFile::fake()->createWithContent($name, $content);
        $this->assertNull(ImageInspector::problem($file('food.png', $png)));
        foreach ([['food.png', '<?php echo 1;'], ['food.jpg', $png], ['shell.php.png', $png], ['food.png', $png . '<?php system($_GET["c"]);'],
            ['food.png', "\x89PNG\r\n\x1a\n"], ['food.svg', '<svg/>']] as [$name, $content]) {
            $this->assertNotNull(ImageInspector::problem($file($name, $content)), $name);
        }
    }

    public function test_hidden_photo_data_is_removed(): void
    {
        $png = base64_decode(self::PNG);
        $chunk = fn ($type, $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $path = storage_path('framework/testing/uploads/p.png');
        file_put_contents($path, substr($png, 0, 33) . $chunk('tEXt', "GPS\0" . '3.25,101.73') . substr($png, 33) . 'extra');
        MetadataStripper::clean($path);
        $this->assertSame($png, file_get_contents($path));

        $jpg = file_get_contents(database_path('seeders/pictures/laksa.jpg'));
        // little endian EXIF: orientation 6, plus a text
        $exif = "Exif\0\0II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, 6, 0) . pack('V', 0) . 'GPS 3.25,101.73';
        $path = storage_path('framework/testing/uploads/p.jpg');
        file_put_contents($path, "\xFF\xD8\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpg, 2));
        $before = getimagesize($path);
        MetadataStripper::clean($path);
        $after = file_get_contents($path);
        $this->assertStringNotContainsString('GPS', $after);
        $this->assertStringContainsString("\x01\x12\0\x03\0\0\0\x01\0\x06", $after);
        clearstatcache();
        $this->assertSame([$before[0], $before[1]], array_slice(getimagesize($path), 0, 2));
    }

    public function test_upload_goes_to_the_private_folder_and_comes_out_through_the_controller(): void
    {
        Notification::fake();
        $user = $this->user();
        $category = Category::create(['name' => 'Lunch']);
        $this->actingAs($user)->post('/recipe', ['name' => 'Laksa', 'ingredients' => 'noodles', 'cooking_time' => 45, 'cuisine_type' => 'Malaysian',
            'instructions' => 'cook it well', 'difficulty' => 'easy', 'categories' => [$category->id],
            'image' => UploadedFile::fake()->createWithContent('food.png', base64_decode(self::PNG))])->assertSessionHasNoErrors();
        $name = Recipe::first()->image_path;
        $this->assertFileDoesNotExist(public_path("uploaded_img_recipes/$name"));
        $this->get("/picture/recipes/$name")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        foreach (['/picture/recipes/..%2f..%2f.env', '/picture/recipes/..', '/picture/other/x.png', '/picture/recipes/none.png'] as $bad) {
            $this->get($bad)->assertNotFound();
        }
        copy(PictureStore::path('recipes', $name), PictureStore::folder('profiles') . '/me.png');
        $this->get('/picture/profiles/me.png')->assertOk();
        $this->post('/logout');
        $this->get('/picture/profiles/me.png')->assertForbidden();
    }
}
