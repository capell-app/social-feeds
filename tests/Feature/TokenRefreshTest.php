<?php

declare(strict_types=1);

use Capell\SocialFeeds\Actions\NotifySocialFeedReconnectRequiredAction;
use Capell\SocialFeeds\Actions\SyncSocialFeedConnectionAction;
use Capell\SocialFeeds\Actions\SyncSocialFeedConnectionsAction;
use Capell\SocialFeeds\Enums\SocialFeedConnectionStatus;
use Capell\SocialFeeds\Enums\SocialFeedSyncOutcome;
use Capell\SocialFeeds\Health\SocialFeedsHealthCheck;
use Capell\SocialFeeds\Models\SocialFeedConnection;
use Capell\SocialFeeds\Tests\TestCase;
use Capell\Tests\Fixtures\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

uses(TestCase::class);

/**
 * @param  array<string, mixed>  $credentials
 * @param  array<string, mixed>  $attributes
 */
function instagramConnection(array $credentials, array $attributes = []): SocialFeedConnection
{
    return SocialFeedConnection::query()->create([
        'provider' => 'instagram',
        'name' => 'Instagram',
        'status' => SocialFeedConnectionStatus::Connected,
        'credentials' => $credentials,
        ...$attributes,
    ]);
}

/** A user who may edit connections, so they receive reconnect alerts. */
function socialFeedsReconnectEditor(): User
{
    Role::findOrCreate('super_admin', 'web');
    $user = User::factory()->createOne();
    $user->assignRole('super_admin');

    return $user;
}

function socialFeedsNotificationCount(Model $user): int
{
    return DatabaseNotification::query()->where('notifiable_id', $user->getKey())->count();
}

function fakeInstagram(): void
{
    Http::fake([
        'https://graph.instagram.com/refresh_access_token*' => Http::response(['access_token' => 'IGrefreshedToken0001', 'token_type' => 'bearer', 'expires_in' => 5184000]),
        'https://graph.instagram.com/me/media*' => Http::response(['data' => []]),
    ]);
}

it('renews a token that is close to expiring and records the new expiry', function (): void {
    fakeInstagram();
    $connection = instagramConnection([
        'access_token' => 'IGoriginalToken0001',
        'expires_at' => CarbonImmutable::now()->addDays(3)->toIso8601String(),
    ]);

    resolve(SyncSocialFeedConnectionAction::class)->sync($connection);

    $credentials = $connection->refresh()->credentials ?? [];

    expect($credentials['access_token'])->toBe('IGrefreshedToken0001')
        ->and(CarbonImmutable::parse(is_string($credentials['expires_at']) ? $credentials['expires_at'] : null)->greaterThan(now()->addDays(50)))->toBeTrue();

    Http::assertSent(static fn ($request): bool => str_contains($request->url(), 'me/media') && str_contains($request->url(), 'IGrefreshedToken0001'));
});

it('renews a token whose expiry is not known yet, and leaves a token with plenty of time alone', function (): void {
    fakeInstagram();
    $unknown = instagramConnection(['access_token' => 'IGoriginalToken0001']);
    resolve(SyncSocialFeedConnectionAction::class)->sync($unknown);

    expect(($unknown->refresh()->credentials ?? [])['access_token'])->toBe('IGrefreshedToken0001');

    Http::fake(['https://graph.instagram.com/me/media*' => Http::response(['data' => []])]);
    $fresh = instagramConnection([
        'access_token' => 'IGplentyOfTime0001',
        'expires_at' => CarbonImmutable::now()->addDays(40)->toIso8601String(),
    ], ['name' => 'Fresh']);
    resolve(SyncSocialFeedConnectionAction::class)->sync($fresh);

    expect(($fresh->refresh()->credentials ?? [])['access_token'])->toBe('IGplentyOfTime0001');
    Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), 'refresh_access_token'));
});

it('flags a connection for reconnecting, alerts once and stops retrying until credentials are saved again', function (): void {
    $state = new stdClass;
    $state->rejecting = true;
    Http::fake(static function ($request) use ($state) {
        if ($state->rejecting) {
            return Http::response(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token.']], 400);
        }

        return str_contains($request->url(), 'refresh_access_token')
            ? Http::response(['access_token' => 'IGnewToken000000001', 'expires_in' => 5184000])
            : Http::response(['data' => []]);
    });
    $editor = socialFeedsReconnectEditor();
    $connection = instagramConnection(['access_token' => 'IGexpiredToken0001', 'expires_at' => CarbonImmutable::now()->subDay()->toIso8601String()]);

    $first = resolve(SyncSocialFeedConnectionAction::class)->sync($connection);

    expect($first->outcome)->toBe(SocialFeedSyncOutcome::ReconnectRequired)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error)
        ->and($connection->needsReconnect())->toBeTrue()
        ->and($connection->last_sync_error)->not->toContain('IGexpiredToken0001')
        ->and(socialFeedsNotificationCount($editor))->toBe(1);

    // A manual retry fails the same way but does not alert again.
    resolve(SyncSocialFeedConnectionAction::class)->sync($connection, retryFailed: true);
    expect(socialFeedsNotificationCount($editor))->toBe(1);

    // The scheduled run leaves it alone, so it neither calls the provider nor counts a failure.
    $sent = count(Http::recorded());
    $scheduled = SyncSocialFeedConnectionsAction::run();
    expect($scheduled->failed)->toBe(0)->and($scheduled->skipped)->toBe(0)->and(count(Http::recorded()))->toBe($sent);

    // Saving different credentials is what makes it eligible again, and a good sync clears the flag.
    $state->rejecting = false;
    $connection->forceFill(['credentials' => ['access_token' => 'IGpastedToken000001']])->save();
    $repaired = SyncSocialFeedConnectionsAction::run();

    expect($repaired->succeeded)->toBe(1)
        ->and($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Connected)
        ->and($connection->needsReconnect())->toBeFalse()
        ->and($connection->reconnect_fingerprint)->toBeNull();
});

it('does not ask for a reconnect when Instagram is only throttling or down', function (): void {
    config()->set('capell-social-feeds.http.retry_times', 1);
    Http::fake(['https://graph.instagram.com/*' => Http::response(['error' => ['code' => 4, 'message' => 'Rate limit']], 429)]);
    $connection = instagramConnection(['access_token' => 'IGgoodToken00000001', 'expires_at' => CarbonImmutable::now()->addDays(30)->toIso8601String()]);

    $result = resolve(SyncSocialFeedConnectionAction::class)->sync($connection);

    expect($result->outcome)->toBe(SocialFeedSyncOutcome::Failed)
        ->and($connection->refresh()->needsReconnect())->toBeFalse();
});

it('reports connections that need reconnecting in the health check', function (): void {
    $connection = instagramConnection(['access_token' => 'IGexpiredToken0001'], ['status' => SocialFeedConnectionStatus::Error]);
    $connection->forceFill(['meta' => ['reconnect_required_at' => now()->toIso8601String()]])->save();

    $result = (new SocialFeedsHealthCheck)->failingConnectionsCheck();

    expect($result->passed)->toBeFalse()
        ->and($result->message)->toContain('1 of them need reconnecting');
});

it('notifies only people who may edit the connection', function (): void {
    $editor = socialFeedsReconnectEditor();
    $bystander = User::factory()->createOne();
    $connection = instagramConnection(['access_token' => 'IGexpiredToken0001']);

    expect(NotifySocialFeedReconnectRequiredAction::run($connection))->toBe(1)
        ->and(socialFeedsNotificationCount($editor))->toBe(1)
        ->and(socialFeedsNotificationCount($bystander))->toBe(0);
});

it('fingerprints credentials with a keyed hash that changes only when they change', function (): void {
    $connection = instagramConnection(['access_token' => 'IGoriginalToken0001']);
    $first = $connection->credentialsFingerprint();

    // Saving again re-encrypts the same value with new bytes, but the fingerprint must not move.
    $connection->forceFill(['name' => 'Renamed'])->save();
    $connection->forceFill(['credentials' => ['access_token' => 'IGoriginalToken0001']])->save();

    expect($connection->refresh()->credentialsFingerprint())->toBe($first)
        ->and($first)->toMatch('/^[0-9a-f]{64}$/')
        ->and($first)->not->toBe(hash('sha256', json_encode(['access_token' => 'IGoriginalToken0001'], JSON_THROW_ON_ERROR)))
        ->and($first)->toBe(hash_hmac('sha256', json_encode(['access_token' => 'IGoriginalToken0001'], JSON_THROW_ON_ERROR), config()->string('app.key')));

    $connection->forceFill(['credentials' => ['access_token' => 'IGdifferentToken0002']])->save();
    expect($connection->refresh()->credentialsFingerprint())->not->toBe($first);

    // A different application key gives a different fingerprint, so it cannot be recomputed without the key.
    config()->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
    expect($connection->credentialsFingerprint())->not->toBe(hash_hmac('sha256', json_encode(['access_token' => 'IGdifferentToken0002'], JSON_THROW_ON_ERROR), 'x'));
});

it('stores the fingerprint of refused credentials and keeps it out of serialised output', function (): void {
    Http::fake(['https://graph.instagram.com/*' => Http::response(['error' => ['code' => 190]], 400)]);
    $connection = instagramConnection(['access_token' => 'IGexpiredToken0001', 'expires_at' => CarbonImmutable::now()->subDay()->toIso8601String()]);
    $expected = $connection->credentialsFingerprint();

    resolve(SyncSocialFeedConnectionAction::class)->sync($connection);
    $connection->refresh();

    expect($connection->reconnect_fingerprint)->toBe($expected)
        ->and($connection->toArray())->not->toHaveKeys(['credentials', 'reconnect_fingerprint'])
        ->and($connection->toJson())->not->toContain($expected)->not->toContain('IGexpiredToken0001')
        ->and(json_encode($connection->meta))->not->toContain($expected)
        ->and($connection->last_sync_error)->not->toContain($expected);
});

it('renews a token close to expiring without a manual fetch and leaves the rest alone', function (): void {
    fakeInstagram();
    $expiring = instagramConnection(['access_token' => 'IGexpiringToken001', 'expires_at' => CarbonImmutable::now()->addDays(3)->toIso8601String()], ['name' => 'Expiring']);
    $plenty = instagramConnection(['access_token' => 'IGplentyOfTime0001', 'expires_at' => CarbonImmutable::now()->addDays(40)->toIso8601String()], ['name' => 'Plenty']);

    $this->artisan('capell:social-feeds:renew-credentials')->assertSuccessful();

    expect(($expiring->refresh()->credentials ?? [])['access_token'])->toBe('IGrefreshedToken0001')
        ->and(($plenty->refresh()->credentials ?? [])['access_token'])->toBe('IGplentyOfTime0001');
    Http::assertSentCount(2);
});

it('schedules the renewal daily even while the hourly fetch is off', function (): void {
    config()->set('capell-social-feeds.sync_schedule_enabled', false);

    $commands = collect(resolve(Schedule::class)->events())
        ->map(static fn (Event $event): string => (string) $event->command);

    expect($commands->contains(static fn (string $command): bool => str_contains($command, 'capell:social-feeds:renew-credentials')))->toBeTrue()
        ->and($commands->contains(static fn (string $command): bool => str_contains($command, 'capell:social-feeds:sync')))->toBeFalse();
});

it('shows the posts of a token that Instagram does not renew yet, and renews it later', function (): void {
    config()->set('test.instagram_renews', false);
    Http::fake(static function (Request $request) {
        if (! str_contains($request->url(), 'refresh_access_token')) {
            return Http::response(['data' => [['id' => '1', 'caption' => 'First post', 'media_type' => 'IMAGE']]]);
        }

        return config()->boolean('test.instagram_renews')
            ? Http::response(['access_token' => 'IGrefreshedToken0001', 'expires_in' => 5184000])
            : Http::response(['error' => ['code' => 10, 'message' => 'The token is too new.']], 400);
    });
    $connection = instagramConnection(['access_token' => 'IGpastedToday00001']);

    expect(resolve(SyncSocialFeedConnectionAction::class)->sync($connection)->outcome)->toBe(SocialFeedSyncOutcome::Succeeded)
        ->and($connection->items()->count())->toBe(1);

    config()->set('test.instagram_renews', true);
    $this->artisan('capell:social-feeds:renew-credentials')->assertSuccessful();

    expect(($connection->refresh()->credentials ?? [])['access_token'])->toBe('IGrefreshedToken0001');
});

it('renews a token the day after the network was down', function (): void {
    config()->set('capell-social-feeds.http.retry_times', 1);
    config()->set('test.instagram_down', true);
    Http::fake(static function (Request $request) {
        return match (true) {
            config()->boolean('test.instagram_down') => Http::response('', 500),
            str_contains($request->url(), 'refresh_access_token') => Http::response(['access_token' => 'IGrefreshedToken0001', 'expires_in' => 5184000]),
            default => Http::response(['data' => []]),
        };
    });
    $connection = instagramConnection(['access_token' => 'IGexpiringToken001', 'expires_at' => CarbonImmutable::now()->addDays(3)->toIso8601String()]);

    $this->artisan('capell:social-feeds:renew-credentials')->assertSuccessful();
    expect($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Error);

    config()->set('test.instagram_down', false);
    $this->artisan('capell:social-feeds:renew-credentials')->assertSuccessful();

    expect($connection->refresh()->status)->toBe(SocialFeedConnectionStatus::Connected)
        ->and(($connection->credentials ?? [])['access_token'])->toBe('IGrefreshedToken0001');
});
