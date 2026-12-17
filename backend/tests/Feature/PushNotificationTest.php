<?php

namespace Tests\Feature;

use App\Models\PushKey;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifier;
use App\Services\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'https://fcm.googleapis.com/fcm/send/abc';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->makeAthleteUser();
    }

    private function signIn(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('test', ['*'], now()->addHours(12))->plainTextToken);
    }

    private function browser(string $endpoint = self::CHROME): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => WebPush::encode(WebPush::newKeyPair()[0]), 'auth' => WebPush::encode(random_bytes(16))]];
    }

    public function test_encryption_matches_the_example_in_the_standard(): void
    {
        // RFC 8291, section 5 and appendix A.
        $public = 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8';
        $der = hex2bin('30770201010420').WebPush::decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw').hex2bin('a00a06082a8648ce3d030107a144034200').WebPush::decode($public);
        $pem = "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";

        $body = WebPush::encrypt(
            'When I grow up, I want to be a watermelon',
            WebPush::decode('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
            WebPush::decode('BTBZMqHH6r4Tts7J_aSIgg'),
            WebPush::decode('DGv6ra1nlYgDCS1FRnbzlw'),
            $pem,
        );

        $this->assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            WebPush::encode($body)
        );
    }

    public function test_signature_is_valid_for_the_public_key(): void
    {
        [$public, $private] = WebPush::newKeyPair();
        $key = openssl_pkey_get_details(openssl_pkey_get_private($private))['key'];
        $number = function (string $n) {
            $n = ltrim($n, "\0");
            $n = ord($n[0]) > 127 ? "\0".$n : $n;

            return "\x02".chr(strlen($n)).$n;
        };
        for ($i = 0; $i < 600; $i++) { // sometimes a part of the signature starts with a zero byte
            $header = WebPush::authorization(self::CHROME, 'https://fitsync.test', WebPush::encode($public), $private);
            $this->assertSame(1, preg_match('/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/', $header, $m));
            $raw = WebPush::decode($m[3]);
            $this->assertSame(64, strlen($raw));
            $der = $number(substr($raw, 0, 32)).$number(substr($raw, 32));
            $this->assertSame(1, openssl_verify("{$m[1]}.{$m[2]}", "\x30".chr(strlen($der)).$der, $key, OPENSSL_ALGO_SHA256));
        }
        $claims = json_decode(WebPush::decode($m[2]), true);
        $this->assertSame(['https://fcm.googleapis.com', 'https://fitsync.test'], [$claims['aud'], $claims['sub']]);
    }

    public function test_new_notifications_are_sent_once(): void
    {
        Http::fake(['*' => Http::response('', 201)]);
        Notifier::send($this->user, 'Before', 'Nobody was listening yet.');
        PushKey::current();
        $this->travel(5)->seconds();
        $this->signIn($this->user);
        $this->putJson('/api/push/subscription', $this->browser())->assertOk();
        $this->travel(5)->seconds();
        Notifier::send($this->user, 'New booking', 'Secret words', 'booking', '/bookings');
        Notifier::send($this->makeAthleteUser(), 'Other', 'Not subscribed');

        $this->artisan('push:send')->assertSuccessful();
        $this->artisan('push:send')->assertSuccessful();

        $lock = fopen(storage_path('framework/push.lock'), 'c');
        $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB)); // free again
        $this->artisan('push:send')->expectsOutput('Another sender is running.');
        fclose($lock);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === self::CHROME
            && $r->hasHeader('Content-Encoding', 'aes128gcm') && $r->hasHeader('TTL')
            && str_ends_with($r->header('Authorization')[0], 'k='.PushKey::current()->public_key)
            && ! str_contains($r->body(), 'Secret'));
        $this->getJson('/api/notifications')->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.pushed_at');
    }

    public function test_tries_again_when_the_internet_is_down_and_forgets_removed_browsers(): void
    {
        $this->signIn($this->user);
        PushKey::current();
        $this->putJson('/api/push/subscription', $this->browser())->assertOk();
        Notifier::send($this->user, 'Hi', 'There');

        Http::fakeSequence()->pushFailedConnection()->push('', 503)->push('', 410);
        $this->artisan('push:send')->run();
        $this->artisan('push:send')->run();
        $this->assertNull(UserNotification::first()->pushed_at);
        $this->artisan('push:send')->run();
        $this->assertNotNull(UserNotification::first()->pushed_at);
        $this->assertSame(0, PushSubscription::count());

        $this->putJson('/api/push/subscription', $this->browser())->assertOk();
        Notifier::send($this->user, 'Old', 'News');
        $this->travel(61)->minutes();
        $this->artisan('push:send')->assertSuccessful(); // too old; the fake has no answer left
    }

    public function test_stops_at_sign_out_but_not_when_the_session_only_expires(): void
    {
        $browser = $this->browser();
        $this->signIn($this->user);
        PushKey::current();
        $this->putJson('/api/push/subscription', $browser)->assertOk();

        Http::fake(['*' => Http::response('', 201)]);
        $this->travel(13)->hours();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();
        Notifier::send($this->user, 'Next morning', 'Hello');
        $this->artisan('push:send')->run();
        Http::assertSentCount(1);

        $this->signIn($this->user);
        $this->putJson('/api/push/subscription', $browser)->assertOk();
        $this->assertSame(1, PushSubscription::count());
        $this->postJson('/api/logout')->assertSuccessful();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_a_shared_phone_belongs_to_the_last_person_who_signed_in(): void
    {
        $browser = $this->browser();
        $this->signIn($this->user);
        $this->putJson('/api/push/subscription', $browser)->assertOk();

        $other = $this->makeAthleteUser();
        $this->signIn($other);
        $this->putJson('/api/push/subscription', $browser)->assertOk();
        $this->assertSame([$other->id], PushSubscription::pluck('user_id')->all());

        $this->signIn($this->user);
        $this->deleteJson('/api/push/subscription', ['endpoint' => $browser['endpoint']])->assertNoContent();
        $this->assertSame(1, PushSubscription::count()); // not theirs to turn off

        $other->forceFill(['is_active' => false])->save();
        Http::fake();
        Notifier::send($other, 'Hi', 'There');
        $this->artisan('push:send')->run();
        Http::assertNothingSent();
    }

    public function test_only_real_push_services_and_keys_are_accepted(): void
    {
        $this->putJson('/api/push/subscription', $this->browser())->assertUnauthorized();
        $this->signIn($this->user);
        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://push.apple.com.example.test/x', 'https://xfcm.googleapis.com/x', 'https://fcm.googleapis.com:444/x', 'https://a@fcm.googleapis.com/x'] as $url) {
            $this->putJson('/api/push/subscription', $this->browser($url))->assertStatus(422);
        }
        $bad = $this->browser();
        $bad['keys']['p256dh'] = WebPush::encode("\x04".str_repeat('a', 64));
        $this->putJson('/api/push/subscription', $bad)->assertStatus(422);
        $this->putJson('/api/push/subscription', $this->browser('https://web.push.apple.com/abc'))->assertOk();
        $this->putJson('/api/push/subscription', $this->browser('https://updates.push.services.mozilla.com/wpush/v2/abc'))->assertOk();
    }

    public function test_key_stays_the_same_and_is_stored_encrypted(): void
    {
        $this->signIn($this->user);
        $key = $this->getJson('/api/push/key')->assertOk()->assertJsonMissingPath('private_key')->json('key');
        $this->assertSame($key, $this->getJson('/api/push/key')->json('key'));
        $this->assertSame(65, strlen(WebPush::decode($key)));
        $this->assertStringNotContainsString('PRIVATE', PushKey::query()->toBase()->value('private_key'));

        $this->postJson('/api/push/test')->assertOk();
        $this->assertSame('test', UserNotification::first()->type);
    }
}
