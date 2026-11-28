import Button from "@/components/ui/Button";
import PageHero from "@/components/public/PageHero";

export const metadata = { title: "About" };

export default function AboutPage() {
  const pillars = [
    ["🎙️", "The audience decides", "ABG MEDIA CUP puts the power in the hands of viewers, readers and listeners across Bangladesh."],
    ["🛡️", "Verified & fair", "Every vote is tied to a mobile number and validated on our servers — duplicate votes are blocked automatically."],
    ["📊", "Transparent results", "A live leaderboard shows standings in real time, counting valid votes only."],
  ];
  return (
    <>
      <PageHero eyebrow="About the competition" title="About ABG MEDIA CUP" subtitle="A national media competition where audiences vote for their preferred media organizations." />
      <section className="container-page max-w-5xl py-14">
        <div className="grid gap-6 md:grid-cols-3">
          {pillars.map(([icon, title, body]) => (
            <div key={title} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-card">
              <span className="text-3xl" aria-hidden="true">{icon}</span>
              <h2 className="mt-3 font-sans text-lg font-bold text-navy-900">{title}</h2>
              <p className="mt-2 text-sm leading-relaxed text-slate-600">{body}</p>
            </div>
          ))}
        </div>
        <div className="mt-12 rounded-3xl bg-navy-radial px-6 py-12 text-center text-white sm:px-12">
          <p className="font-display text-3xl font-bold sm:text-4xl">One Vote. One Voice. <span className="text-gold-gradient">One Champion.</span></p>
          <p className="mx-auto mt-4 max-w-2xl text-white/70">Television channels, national newspapers, online news portals and radio stations compete for the title of the nation&apos;s favourite media organisation.</p>
          <div className="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
            <Button href="/participants" variant="gold" size="lg">Vote now</Button>
            <Button href="/leaderboard" variant="ghostLight" size="lg">Live leaderboard</Button>
          </div>
        </div>
      </section>
    </>
  );
}
