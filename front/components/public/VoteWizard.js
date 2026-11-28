"use client";

import { useParams } from "next/navigation";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import Button from "@/components/ui/Button";
import { Checkbox, FieldError, Input } from "@/components/ui/Field";
import Modal from "@/components/ui/Modal";
import { ErrorState, LoadingState } from "@/components/ui/States";
import { publicApi } from "@/lib/api";
import { COMPETITION_SLUG } from "@/lib/config";
import { cn, formatDateTime } from "@/lib/format";
import { useAsync } from "@/lib/hooks";
import { isValidEmail, normalizeBdPhone } from "@/lib/phone";
import { useCompetition } from "./CompetitionProvider";
import ParticipantLogo from "./ParticipantLogo";
import NumberCaptcha from "./NumberCaptcha";
import Turnstile from "./Turnstile";

const STEPS = ["Your details", "Verify", "Done"];

function Stepper({ step, otpRequired }) {
  const steps = otpRequired ? STEPS : STEPS.filter((s) => s !== "Verify");
  const current = otpRequired ? step : 0;
  return (
    <ol className="flex items-center gap-2" aria-label="Voting progress">
      {steps.map((label, i) => (
        <li key={label} className="flex flex-1 items-center gap-2">
          <span
            className={cn(
              "flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold transition",
              i < current ? "bg-emerald-500 text-white" : i === current ? "bg-gradient-to-b from-gold-300 to-gold-500 text-navy-950 shadow-gold" : "bg-slate-100 text-slate-400",
            )}
            aria-current={i === current ? "step" : undefined}
          >
            {i < current ? "✓" : i + 1}
          </span>
          <span className={cn("hidden text-xs font-semibold sm:block", i === current ? "text-navy-900" : "text-slate-400")}>{label}</span>
          {i < steps.length - 1 && <span className={cn("h-0.5 flex-1 rounded", i < current ? "bg-emerald-400" : "bg-slate-200")} aria-hidden="true" />}
        </li>
      ))}
    </ol>
  );
}

function useSecondsUntil(iso) {
  const [left, setLeft] = useState(0);
  useEffect(() => {
    if (!iso) return undefined;
    const tick = () => setLeft(Math.max(0, Math.ceil((new Date(iso).getTime() - Date.now()) / 1000)));
    tick();
    const id = setInterval(tick, 1000);
    return () => clearInterval(id);
  }, [iso]);
  return left;
}

function newIdempotencyKey() {
  return typeof crypto !== "undefined" && crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

export default function VoteWizard() {
  const { slug } = useParams();
  const { competition, loading: compLoading } = useCompetition();
  const participantState = useAsync(() => publicApi.participant(slug, COMPETITION_SLUG), [slug]);

  const [step, setStep] = useState(0);
  const [form, setForm] = useState({ name: "", phone: "", email: "", terms: false });
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState(null); // { tone, text }
  const [fatal, setFatal] = useState(null); // { code, message }
  const [verification, setVerification] = useState(null);
  const [otp, setOtp] = useState("");
  const [voteToken, setVoteToken] = useState(null);
  const [receipt, setReceipt] = useState(null);
  const [captchaToken, setCaptchaToken] = useState(null);
  const [captchaReset, setCaptchaReset] = useState(0);
  const [termsOpen, setTermsOpen] = useState(false);
  const [numberCaptchaId, setNumberCaptchaId] = useState(null);
  const [numberCaptchaAnswer, setNumberCaptchaAnswer] = useState("");
  const [numberCaptchaKey, setNumberCaptchaKey] = useState(0);
  const idemKey = useRef(null);
  const otpRef = useRef(null);

  const rules = competition?.rules;
  const otpRequired = rules?.otp_required ?? true;
  const emailRequired = rules?.email_required ?? true;
  const captchaEnabled = Boolean(rules?.captcha_enabled && rules?.captcha_site_key);
  const numberCaptcha = Boolean(rules?.number_captcha_enabled);
  const numberCaptchaLength = rules?.number_captcha_length ?? 4;
  const resendIn = useSecondsUntil(verification?.resend_available_at);
  const onCaptcha = useCallback((t) => setCaptchaToken(t), []);

  useEffect(() => {
    if (step === 1) otpRef.current?.focus();
  }, [step]);

  const participant = participantState.data?.participant;
  const voting = participantState.data?.competition?.voting;

  const phoneE164 = useMemo(() => normalizeBdPhone(form.phone), [form.phone]);

  const handleApiError = (e, fieldMap = {}) => {
    if (e.errors) {
      const mapped = {};
      Object.entries(e.errors).forEach(([k, v]) => (mapped[fieldMap[k] || k] = v[0]));
      setErrors(mapped);
      return;
    }
    if (["already_voted", "phone_blocked", "participant_voting_disabled"].includes(e.code) || e.code?.startsWith("voting_")) {
      setFatal({ code: e.code, message: e.message });
      return;
    }
    setNotice({ tone: "error", text: e.message });
  };

  const submitDetails = async (ev) => {
    ev.preventDefault();
    setNotice(null);
    const errs = {};
    if (form.name.trim().length < 2) errs.name = "Please enter your full name.";
    if (!phoneE164) errs.phone = "Enter a valid Bangladeshi mobile number, e.g. 01712345678.";
    if ((emailRequired || form.email) && !isValidEmail(form.email)) errs.email = "Enter a valid email address.";
    if (!form.terms) errs.terms = "You must accept the terms and conditions.";
    if (captchaEnabled && !captchaToken) errs.captcha = "Please complete the security check.";
    if (numberCaptcha && numberCaptchaAnswer.length !== numberCaptchaLength) errs.captcha_answer = `Please type the ${numberCaptchaLength}-digit number shown in the image.`;
    setErrors(errs);
    if (Object.keys(errs).length) return;

    setBusy(true);
    try {
      const res = await publicApi.requestOtp({
        competition: COMPETITION_SLUG,
        participant: slug,
        name: form.name.trim(),
        phone: form.phone,
        email: form.email.trim() || null,
        terms_accepted: form.terms,
        captcha_token: captchaToken,
        captcha_id: numberCaptcha ? numberCaptchaId : undefined,
        captcha_answer: numberCaptcha ? numberCaptchaAnswer : undefined,
      });
      setVerification(res.data);
      if (res.data.otp_required === false) {
        // No separate confirm step: submit the vote straight away.
        setVoteToken(res.data.vote_token);
        idemKey.current = newIdempotencyKey();
        await castVote(res.data.vote_token);
      } else {
        setOtp("");
        setStep(1);
        setNotice({ tone: "info", text: `We sent a ${rules?.otp_length ?? 6}-digit code to ${res.data.phone_masked}.` });
      }
    } catch (e) {
      if (e.code === "otp_cooldown") setNotice({ tone: "error", text: e.message });
      else if (e.code === "captcha_invalid") setErrors({ captcha_answer: e.message });
      else handleApiError(e, { phone_e164: "phone", terms_accepted: "terms", captcha_id: "captcha_answer" });
      // The number challenge is single-use on the server: always load a fresh one after an attempt.
      if (numberCaptcha) setNumberCaptchaKey((n) => n + 1);
      if (captchaEnabled) {
        setCaptchaToken(null);
        setCaptchaReset((n) => n + 1);
      }
    } finally {
      setBusy(false);
    }
  };

  const submitOtp = async (ev) => {
    ev?.preventDefault();
    setNotice(null);
    if (!/^\d{4,8}$/.test(otp)) {
      setErrors({ otp: "Enter the code from the SMS." });
      return;
    }
    setBusy(true);
    try {
      const res = await publicApi.verifyOtp(verification.verification_id, otp);
      setVoteToken(res.data.vote_token);
      idemKey.current = newIdempotencyKey();
      setErrors({});
      await castVote(res.data.vote_token);
    } catch (e) {
      if (e.code === "otp_invalid") setErrors({ otp: `${e.message} ${e.meta?.attempts_remaining ?? ""} attempt(s) remaining.` });
      else if (["otp_expired", "otp_locked"].includes(e.code)) setErrors({ otp: e.message });
      else handleApiError(e);
    } finally {
      setBusy(false);
    }
  };

  const resend = async () => {
    setBusy(true);
    setNotice(null);
    try {
      const res = await publicApi.resendOtp(verification.verification_id);
      setVerification((v) => ({ ...v, ...res.data }));
      setOtp("");
      setErrors({});
      setNotice({ tone: "info", text: "A new code has been sent." });
    } catch (e) {
      if (e.code === "verification_not_found" || e.code === "otp_locked" || e.code === "otp_send_limit") {
        setNotice({ tone: "error", text: e.message });
      } else handleApiError(e);
    } finally {
      setBusy(false);
    }
  };

  /** Records the vote. Retries reuse the same Idempotency-Key, so a vote is never counted twice. */
  const castVote = async (token = voteToken) => {
    setBusy(true);
    setNotice(null);
    try {
      const res = await publicApi.submitVote(token, idemKey.current);
      setReceipt({ ...res.data, message: res.message });
      setStep(3);
      if (typeof window !== "undefined") window.scrollTo({ top: 0, behavior: "smooth" });
    } catch (e) {
      if (e.code === "vote_token_expired" || e.code === "invalid_vote_token") {
        setNotice({ tone: "error", text: e.message });
        setStep(0);
        setVoteToken(null);
      } else handleApiError(e);
      // The security number was used up by this attempt; show a fresh one for the next try.
      if (numberCaptcha) setNumberCaptchaKey((n) => n + 1);
    } finally {
      setBusy(false);
    }
  };

  if (compLoading || (participantState.loading && !participantState.data)) return <LoadingState className="pt-40" label="Preparing your ballot…" />;
  if (participantState.error) {
    return (
      <div className="pt-32 pb-20">
        <ErrorState title="Participant not found" error={participantState.error} />
        <div className="text-center"><Button href="/participants" variant="outline">Choose a participant</Button></div>
      </div>
    );
  }

  const closed = !voting?.is_open || !participant?.can_vote;

  return (
    <section className="bg-slate-50 pb-20 pt-24 sm:pt-32">
      <div className="container-page max-w-2xl">
        <div className="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl">
          <div className="bg-navy-radial flex items-center gap-4 px-5 py-6 text-white sm:px-8">
            <ParticipantLogo participant={participant} size="lg" className="ring-2 ring-gold-400/60" />
            <div className="min-w-0">
              <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-300">You are voting for</p>
              <h1 className="truncate font-display text-2xl font-bold sm:text-3xl">{participant.name}</h1>
              <p className="text-sm text-white/70">{participant.category.name}</p>
            </div>
          </div>

          <div className="px-5 py-6 sm:px-8 sm:py-8">
            {fatal ? (
              <FatalNotice fatal={fatal} />
            ) : closed && step < 3 ? (
              <FatalNotice fatal={{ code: "closed", message: !participant.voting_enabled ? "Voting is currently disabled for this participant." : voting?.message || "Voting is closed." }} />
            ) : (
              <>
                {step < 3 && <div className="mb-8"><Stepper step={step} otpRequired={otpRequired} /></div>}

                {notice && (
                  <div className={cn("mb-5 rounded-xl px-4 py-3 text-sm", notice.tone === "error" ? "bg-red-50 text-red-800 ring-1 ring-red-200" : "bg-navy-50 text-navy-800 ring-1 ring-navy-100")} role={notice.tone === "error" ? "alert" : "status"}>
                    {notice.text}
                  </div>
                )}

                {step === 0 && (
                  <form onSubmit={submitDetails} noValidate className="space-y-5">
                    <Input id="name" label="Full name" required autoComplete="name" value={form.name} error={errors.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="e.g. Rahim Uddin" maxLength={120} />
                    <Input
                      id="phone" label="Mobile number" required type="tel" inputMode="tel" autoComplete="tel"
                      value={form.phone} error={errors.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })}
                      placeholder="01XXXXXXXXX" maxLength={20}
                      hint={phoneE164 ? `Verified number will be ${phoneE164}` : "Bangladeshi mobile number. Your number is your voter identity."}
                    />
                    <Input id="email" required={emailRequired} type="email" inputMode="email" autoComplete="email" value={form.email} error={errors.email} onChange={(e) => setForm({ ...form, email: e.target.value })} placeholder="you@example.com" maxLength={190} hint={emailRequired ? undefined : "Optional."} label={emailRequired ? "Email address" : "Email address (optional)"} />
                    <Checkbox
                      id="terms"
                      checked={form.terms}
                      error={errors.terms}
                      onChange={(e) => setForm({ ...form, terms: e.target.checked })}
                      label={<>I accept the <button type="button" className="font-semibold text-navy-700 underline decoration-gold-400 underline-offset-2" onClick={() => setTermsOpen(true)}>terms and conditions</button> and confirm this is my own mobile number.</>}
                    />
                    {numberCaptcha && (
                      <NumberCaptcha
                        length={numberCaptchaLength}
                        value={numberCaptchaAnswer}
                        onChange={setNumberCaptchaAnswer}
                        onChallenge={setNumberCaptchaId}
                        refreshKey={numberCaptchaKey}
                        error={errors.captcha_answer}
                      />
                    )}
                    {captchaEnabled && (
                      <div>
                        <Turnstile siteKey={rules.captcha_site_key} onToken={onCaptcha} resetKey={captchaReset} />
                        <FieldError id="captcha-error">{errors.captcha}</FieldError>
                      </div>
                    )}
                    <Button type="submit" variant="gold" size="lg" loading={busy} className="w-full">
                      {otpRequired ? "Send verification code" : "Submit my vote"}
                    </Button>
                    <p className="text-center text-xs text-slate-500">
                      {rules?.vote_mode === "per_participant" ? "Each mobile number may vote once for each participant." : "Each mobile number may cast only one vote in this competition."}
                    </p>
                  </form>
                )}

                {step === 1 && (
                  <form onSubmit={submitOtp} noValidate className="space-y-5">
                    <div>
                      <label htmlFor="otp" className="mb-2 block text-sm font-medium text-navy-900">Enter the verification code sent to {verification?.phone_masked}</label>
                      <input
                        id="otp" ref={otpRef} value={otp}
                        onChange={(e) => setOtp(e.target.value.replace(/\D/g, "").slice(0, rules?.otp_length ?? 6))}
                        inputMode="numeric" autoComplete="one-time-code" pattern="\d*" maxLength={rules?.otp_length ?? 6}
                        className={cn("block h-16 w-full rounded-xl border text-center font-mono text-3xl tracking-[0.6em] text-navy-950 focus:outline-none focus:ring-2", errors.otp ? "border-red-400 focus:ring-red-100" : "border-slate-300 focus:border-navy-500 focus:ring-navy-100")}
                        aria-invalid={errors.otp ? "true" : undefined} aria-describedby="otp-error"
                        placeholder="••••••"
                      />
                      <FieldError id="otp-error">{errors.otp}</FieldError>
                      {verification?.expires_at && <p className="mt-2 text-xs text-slate-500">Code expires at {formatDateTime(verification.expires_at, { day: undefined, month: undefined, year: undefined })}.</p>}
                      {verification?.debug_otp && (
                        <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-amber-200">Development mode (SMS log driver): your code is <strong className="font-mono">{verification.debug_otp}</strong></p>
                      )}
                    </div>
                    <Button type="submit" variant="gold" size="lg" loading={busy} className="w-full">Verify & submit vote</Button>
                    <div className="flex items-center justify-between text-sm">
                      <button type="button" className="font-medium text-slate-600 hover:text-navy-800" onClick={() => { setStep(0); setNotice(null); setErrors({}); }}>← Change details</button>
                      <button type="button" disabled={resendIn > 0 || busy} onClick={resend} className="font-semibold text-navy-700 disabled:cursor-not-allowed disabled:text-slate-400">
                        {resendIn > 0 ? `Resend code in ${resendIn}s` : "Resend code"}
                      </button>
                    </div>
                  </form>
                )}

                {step === 3 && receipt && (
                  <div className="text-center">
                    <div className="mx-auto flex h-20 w-20 animate-fade-up items-center justify-center rounded-full bg-gradient-to-b from-gold-200 to-gold-500 text-4xl shadow-gold" aria-hidden="true">🏆</div>
                    <h2 className="mt-6 font-display text-3xl font-bold text-navy-950">Vote recorded!</h2>
                    <p className="mt-2 text-slate-600">{receipt.message}</p>
                    <dl className="mx-auto mt-6 max-w-sm space-y-2 rounded-2xl bg-slate-50 p-5 text-left text-sm ring-1 ring-slate-200">
                      <div className="flex justify-between gap-4"><dt className="text-slate-500">Participant</dt><dd className="font-semibold text-navy-900">{receipt.participant.name}</dd></div>
                      <div className="flex justify-between gap-4"><dt className="text-slate-500">Time</dt><dd className="text-navy-900">{formatDateTime(receipt.voted_at)}</dd></div>
                      <div className="flex justify-between gap-4"><dt className="text-slate-500">Receipt</dt><dd className="truncate font-mono text-xs text-navy-900" title={receipt.receipt}>{receipt.receipt.slice(0, 18)}…</dd></div>
                    </dl>
                    <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
                      <Button href="/leaderboard" variant="gold">View leaderboard</Button>
                      <Button href={`/participants/${participant.slug}`} variant="outline">Back to {participant.name}</Button>
                    </div>
                  </div>
                )}
              </>
            )}
          </div>
        </div>
      </div>

      <Modal open={termsOpen} onClose={() => setTermsOpen(false)} title="Terms and conditions" size="lg"
        footer={<Button variant="gold" onClick={() => { setForm((f) => ({ ...f, terms: true })); setTermsOpen(false); }}>I accept</Button>}>
        <div className="whitespace-pre-line text-sm leading-relaxed text-slate-700">{competition?.content?.terms_and_conditions}</div>
      </Modal>
    </section>
  );
}

function FatalNotice({ fatal }) {
  const already = fatal.code === "already_voted";
  return (
    <div className="py-6 text-center" role="alert">
      <div className={cn("mx-auto flex h-14 w-14 items-center justify-center rounded-full text-2xl", already ? "bg-navy-50 text-navy-600" : "bg-amber-50 text-amber-600")} aria-hidden="true">{already ? "✓" : "!"}</div>
      <h2 className="mt-4 font-display text-2xl font-bold text-navy-950">{already ? "You have already voted" : "Voting unavailable"}</h2>
      <p className="mx-auto mt-2 max-w-md text-slate-600">{already ? `${fatal.message} Thank you for taking part in ABG MEDIA CUP!` : fatal.message}</p>
      <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
        <Button href="/leaderboard" variant="gold">View leaderboard</Button>
        <Button href="/participants" variant="outline">All participants</Button>
      </div>
    </div>
  );
}
