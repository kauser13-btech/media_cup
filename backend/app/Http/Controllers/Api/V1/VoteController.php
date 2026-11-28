<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vote\RequestOtpRequest;
use App\Http\Requests\Vote\ResendOtpRequest;
use App\Http\Requests\Vote\SubmitVoteRequest;
use App\Http\Requests\Vote\VerifyOtpRequest;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\Vote;
use App\Services\Security\NumberCaptcha;
use App\Services\Settings\CompetitionSettings;
use App\Services\Voting\OtpService;
use App\Services\Voting\VoteService;
use App\Services\Voting\VotingEligibility;
use App\Support\ApiResponse;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoteController extends Controller
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly VoteService $votes,
    ) {}

    /** POST /votes/request-otp */
    public function requestOtp(RequestOtpRequest $request): JsonResponse
    {
        $competition = $request->competition();
        $entry = CompetitionParticipant::query()
            ->where('competition_id', $competition->id)
            ->whereHas('participant', fn ($q) => $q->withoutTrashed()->where('slug', $request->input('participant')))
            ->with('participant')
            ->firstOrFail();

        $result = $this->otp->request($competition, $entry, [
            'name' => $request->input('name'),
            'phone' => $request->input('phone_e164'),
            'email' => $request->input('email'),
            'captcha_token' => $request->input('captcha_token'),
            'captcha_id' => $request->input('captcha_id'),
            'captcha_answer' => $request->input('captcha_answer'),
        ], $request->ip(), $request->userAgent());

        $v = $result['verification'];

        return ApiResponse::ok(array_filter([
            'verification_id' => $v->uuid,
            'otp_required' => $result['otp_required'],
            'phone_masked' => PhoneNumber::mask($v->phone),
            'expires_at' => $v->otp_expires_at?->toIso8601String(),
            'resend_available_at' => $v->last_sent_at?->addSeconds(config('voting.otp.resend_cooldown_seconds'))->toIso8601String(),
            'vote_token' => $result['vote_token'],
            'vote_token_expires_at' => $result['vote_token'] ? $v->vote_token_expires_at?->toIso8601String() : null,
            'debug_otp' => $result['debug_otp'],
        ], fn ($x) => $x !== null), $result['otp_required'] ? 'A verification code has been sent to your mobile number.' : 'Details confirmed. You can now submit your vote.');
    }

    /** GET /votes/captcha — a fresh single-use "type the number" challenge (PNG data URI). */
    public function captcha(NumberCaptcha $captcha): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $captcha->create()])->header('Cache-Control', 'no-store');
    }

    /** POST /votes/resend-otp */
    public function resendOtp(ResendOtpRequest $request): JsonResponse
    {
        $result = $this->otp->resend($request->input('verification_id'), $request->ip());
        $v = $result['verification'];

        return ApiResponse::ok(array_filter([
            'verification_id' => $v->uuid,
            'expires_at' => $v->otp_expires_at?->toIso8601String(),
            'resend_available_at' => $v->last_sent_at?->addSeconds(config('voting.otp.resend_cooldown_seconds'))->toIso8601String(),
            'debug_otp' => $result['debug_otp'],
        ]), 'A new verification code has been sent.');
    }

    /** POST /votes/verify-otp */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $result = $this->otp->verify($request->input('verification_id'), $request->input('otp'), $request->ip());

        return ApiResponse::ok([
            'vote_token' => $result['vote_token'],
            'vote_token_expires_at' => $result['verification']->vote_token_expires_at?->toIso8601String(),
        ], 'Mobile number verified.');
    }

    /** POST /votes/submit  (header: Idempotency-Key) */
    public function submit(SubmitVoteRequest $request, CompetitionSettings $settings): JsonResponse
    {
        $vote = $this->votes->submit(
            $request->input('vote_token'),
            $request->input('idempotency_key'),
            $request->ip(),
            $request->userAgent(),
        );
        $vote->loadMissing('participant', 'competition');

        return ApiResponse::created($this->receipt($vote), $settings->get($vote->competition, 'success_message'));
    }

    /** GET /votes/status?competition=slug[&receipt=uuid] */
    public function status(Request $request, VotingEligibility $eligibility): JsonResponse
    {
        $request->validate([
            'competition' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'uuid'],
        ]);

        $competition = $request->filled('competition')
            ? Competition::query()->where('slug', $request->string('competition'))->firstOrFail()
            : (Competition::default() ?? abort(404));

        $data = ['competition' => $competition->slug, 'voting' => $eligibility->competitionState($competition)];
        if ($request->filled('receipt')) {
            $vote = Vote::query()->where('uuid', $request->input('receipt'))->where('competition_id', $competition->id)->with('participant')->first();
            $data['receipt'] = $vote ? $this->receipt($vote) : null;
        }

        return ApiResponse::ok($data);
    }

    private function receipt(Vote $vote): array
    {
        return [
            'receipt' => $vote->uuid,
            'status' => $vote->status->value,
            'voted_at' => $vote->voted_at?->toIso8601String(),
            'participant' => ['name' => $vote->participant->name, 'slug' => $vote->participant->slug],
        ];
    }
}
