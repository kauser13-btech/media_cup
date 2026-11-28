import PageHero from "@/components/public/PageHero";

export const metadata = { title: "Privacy Policy" };

const sections = [
  ["Information we collect", "When you vote we collect your full name, mobile number and email address, together with technical information such as your IP address, browser type and the time of your vote."],
  ["Why we collect it", "Your mobile number is your voter identity and may be verified with a one-time SMS code. We use this information only to verify voters, prevent duplicate or fraudulent votes, and administer the competition."],
  ["How it is protected", "Data is transmitted over encrypted connections. Verification codes are stored only in hashed form. Access to voter information is restricted to authorised administrators and every access to sensitive data is logged."],
  ["Sharing", "We do not sell or rent your personal information. Aggregated, anonymous statistics (such as vote totals) are published on the leaderboard."],
  ["Retention", "Vote records are retained for the duration of the competition and for a reasonable period afterwards for audit purposes. Unused verification requests are deleted automatically."],
  ["Your choices", "Participation is voluntary. To ask about the information held about you, contact the organisers using the details published on the competition website."],
];

export default function PrivacyPage() {
  return (
    <>
      <PageHero eyebrow="Legal" title="Privacy Policy" subtitle="How ABG MEDIA CUP collects, uses and protects voter information." />
      <section className="container-page max-w-3xl space-y-6 py-14">
        {sections.map(([title, body]) => (
          <div key={title} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-card">
            <h2 className="font-sans text-lg font-bold text-navy-900">{title}</h2>
            <p className="mt-2 leading-relaxed text-slate-600">{body}</p>
          </div>
        ))}
      </section>
    </>
  );
}
