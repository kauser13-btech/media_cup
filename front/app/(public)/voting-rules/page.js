import Button from "@/components/ui/Button";
import ManagedContent from "@/components/public/ManagedContent";
import PageHero from "@/components/public/PageHero";
import RulesSummary from "@/components/public/RulesSummary";

export const metadata = { title: "Voting Rules" };

export default function VotingRulesPage() {
  return (
    <>
      <PageHero eyebrow="Fair play" title="Voting Rules" subtitle="One vote. One voice. Every vote is verified to keep the competition fair." />
      <section className="container-page max-w-3xl py-14">
        <RulesSummary />
        <div className="mt-10 rounded-2xl border border-slate-200 bg-white p-6 shadow-card sm:p-8">
          <h2 className="mb-4 font-sans text-lg font-bold text-navy-900">How voting works</h2>
          <ManagedContent field="voting_rules" />
        </div>
        <div className="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-card sm:p-8">
          <h2 className="mb-4 font-sans text-lg font-bold text-navy-900">Fraud prevention</h2>
          <div className="prose-rules">
            <p>Every vote is validated on our servers. Duplicate votes are blocked automatically, even if submitted at the same moment from several devices.</p>
            <p>Automated, bulk or fraudulent voting is monitored. Votes found to be invalid are excluded from the leaderboard, and abusive mobile numbers may be blocked.</p>
          </div>
        </div>
        <div className="mt-10 text-center"><Button href="/participants" variant="gold" size="lg">Choose a participant</Button></div>
      </section>
    </>
  );
}
