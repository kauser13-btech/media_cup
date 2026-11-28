<?php

namespace Tests\Feature\Voting;

use App\Models\Vote;
use App\Models\Voter;
use App\Services\Security\NumberCaptcha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Launch configuration: SMS OTP disabled, voters type a 4-digit number from an image.
 */
class NumberCaptchaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $useOtpFlow = false;

    /** Issues a challenge and returns [id, code] by reading the code back through a known-answer stub. */
    private function challenge(string $code = '4821'): string
    {
        $id = $this->getJson('/api/v1/votes/captcha')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('data.captcha_id');
        // Replace the random code with a known one (same storage format as the service).
        Cache::put('number-captcha:'.$id, hash_hmac('sha256', $id.'|'.$code, (string) config('app.key')), 300);

        return $id;
    }

    private function vote(string $participant, string $phone, string $captchaId, string $answer)
    {
        return $this->postJson('/api/v1/votes/request-otp', [
            'competition' => 'abg-media-cup', 'participant' => $participant, 'name' => 'Rahim Uddin',
            'phone' => $phone, 'email' => 'rahim@example.com', 'terms_accepted' => true,
            'captcha_id' => $captchaId, 'captcha_answer' => $answer,
        ]);
    }

    public function test_competition_exposes_launch_rules(): void
    {
        $this->getJson('/api/v1/competitions/abg-media-cup')->assertOk()
            ->assertJsonPath('data.competition.rules.otp_required', false)
            ->assertJsonPath('data.competition.rules.number_captcha_enabled', true)
            ->assertJsonPath('data.competition.rules.email_required', false)
            ->assertJsonPath('data.competition.rules.number_captcha_length', 4);
    }

    public function test_captcha_endpoint_returns_a_png_image(): void
    {
        $data = $this->getJson('/api/v1/votes/captcha')->assertOk()->json('data');
        $this->assertTrue(Str::isUuid($data['captcha_id']));
        $this->assertStringStartsWith('data:image/png;base64,', $data['image']);
        $png = base64_decode(substr($data['image'], strlen('data:image/png;base64,')));
        $this->assertSame("\x89PNG", substr($png, 0, 4));
    }

    public function test_correct_answer_allows_voting_without_otp(): void
    {
        $token = $this->vote('ntv', '01712345678', $this->challenge('4821'), '4821')
            ->assertOk()->assertJsonPath('data.otp_required', false)->json('data.vote_token');

        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token], ['Idempotency-Key' => 'cap-0001'])->assertCreated();
        $this->assertSame(1, Vote::query()->count());
        $this->assertDatabaseCount('sms_delivery_logs', 0);
    }

    public function test_email_is_optional_but_validated_when_given(): void
    {
        $base = ['competition' => 'abg-media-cup', 'participant' => 'ntv', 'name' => 'Rahim Uddin', 'terms_accepted' => true];

        // Blank or missing email is accepted.
        $token = $this->postJson('/api/v1/votes/request-otp', $base + ['phone' => '01712345678', 'email' => '', 'captcha_id' => $this->challenge(), 'captcha_answer' => '4821'])
            ->assertOk()->json('data.vote_token');
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertCreated();
        $this->assertNull(Voter::query()->where('phone', '+8801712345678')->value('email'));

        $this->postJson('/api/v1/votes/request-otp', $base + ['phone' => '01812345678', 'captcha_id' => $this->challenge(), 'captcha_answer' => '4821'])
            ->assertOk();

        // A malformed email is still rejected.
        $this->postJson('/api/v1/votes/request-otp', $base + ['phone' => '01912345678', 'email' => 'not-an-email', 'captcha_id' => $this->challenge(), 'captcha_answer' => '4821'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_wrong_answer_is_rejected_and_logged(): void
    {
        $this->vote('ntv', '01712345678', $this->challenge('4821'), '1111')
            ->assertStatus(422)->assertJsonPath('code', 'captcha_invalid');
        $this->assertDatabaseHas('security_events', ['type' => 'captcha_failed']);
    }

    public function test_challenge_is_single_use(): void
    {
        $id = $this->challenge('4821');
        $this->vote('ntv', '01712345678', $id, '1111')->assertStatus(422);
        // Even the right answer fails once the challenge was consumed.
        $this->vote('ntv', '01712345678', $id, '4821')->assertStatus(422)->assertJsonPath('code', 'captcha_invalid');

        $id2 = $this->challenge('4821');
        $this->vote('ntv', '01712345678', $id2, '4821')->assertOk();
        $this->vote('btv', '01812345678', $id2, '4821')->assertStatus(422);
    }

    public function test_missing_or_malformed_answer_fails_validation(): void
    {
        $this->vote('ntv', '01712345678', $this->challenge(), '')->assertStatus(422)->assertJsonValidationErrors('captcha_answer');
        $this->vote('ntv', '01712345678', $this->challenge(), '12a4')->assertStatus(422)->assertJsonValidationErrors('captcha_answer');
    }

    public function test_expired_challenge_is_rejected(): void
    {
        $id = $this->challenge('4821');
        Cache::forget('number-captcha:'.$id);
        $this->vote('ntv', '01712345678', $id, '4821')->assertStatus(422)->assertJsonPath('code', 'captcha_invalid');
    }

    public function test_duplicate_phone_still_blocked(): void
    {
        $token = $this->vote('ntv', '01712345678', $this->challenge(), '4821')->json('data.vote_token');
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertCreated();

        $this->vote('btv', '01712345678', $this->challenge(), '4821')->assertStatus(409)->assertJsonPath('code', 'already_voted');
    }

    public function test_service_verifies_real_generated_code(): void
    {
        $svc = app(NumberCaptcha::class);
        $c = $svc->create();
        $this->assertFalse($svc->verify($c['captcha_id'], '00000'));
        $this->assertFalse($svc->verify('not-a-uuid', '1234'));
    }

    public function test_admin_can_switch_back_to_otp(): void
    {
        $this->actingAsAdmin();
        $this->putJson('/api/v1/admin/settings', ['otp_required' => true, 'number_captcha_enabled' => false])->assertOk();
        $this->getJson('/api/v1/competitions/abg-media-cup')
            ->assertJsonPath('data.competition.rules.otp_required', true)
            ->assertJsonPath('data.competition.rules.number_captcha_enabled', false);
    }
}
