import ManagedContent from "@/components/public/ManagedContent";
import PageHero from "@/components/public/PageHero";

export const metadata = { title: "Terms and Conditions" };

export default function TermsPage() {
  return (
    <>
      <PageHero eyebrow="Legal" title="Terms and Conditions" subtitle="Please read these terms before casting your vote." />
      <section className="container-page max-w-3xl py-14">
        <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-card sm:p-8">
          <ManagedContent field="terms_and_conditions" />
        </div>
      </section>
    </>
  );
}
