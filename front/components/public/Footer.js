import Link from "next/link";
import Logo from "./Logo";

export default function Footer() {
  return (
    <footer className="mt-auto bg-navy-950 text-white/70">
      <div className="gold-rule" />
      <div className="container-page grid gap-10 py-12 sm:grid-cols-2 lg:grid-cols-4">
        <div className="lg:col-span-2">
          <Logo light />
          <p className="mt-4 max-w-md text-sm leading-relaxed">
            A national media competition where audiences vote for their preferred television channels, newspapers, online news portals and radio stations in Bangladesh.
          </p>
          <p className="mt-4 font-display text-lg text-gold-300">One Vote. One Voice. One Champion.</p>
        </div>
        <div>
          <h3 className="font-sans text-sm font-semibold uppercase tracking-wider text-white">Competition</h3>
          <ul className="mt-4 space-y-2 text-sm">
            <li><Link className="hover:text-gold-300" href="/participants">Participants</Link></li>
            <li><Link className="hover:text-gold-300" href="/leaderboard">Live Leaderboard</Link></li>
            <li><Link className="hover:text-gold-300" href="/voting-rules">Voting Rules</Link></li>
            <li><Link className="hover:text-gold-300" href="/about">About</Link></li>
          </ul>
        </div>
        <div>
          <h3 className="font-sans text-sm font-semibold uppercase tracking-wider text-white">Legal</h3>
          <ul className="mt-4 space-y-2 text-sm">
            <li><Link className="hover:text-gold-300" href="/terms-and-conditions">Terms &amp; Conditions</Link></li>
            <li><Link className="hover:text-gold-300" href="/privacy-policy">Privacy Policy</Link></li>
          </ul>
        </div>
      </div>
      <div className="border-t border-white/10">
        <div className="container-page flex flex-col items-center justify-between gap-2 py-5 text-xs sm:flex-row">
          <p>© ABG MEDIA CUP. All rights reserved.</p>
          <p>Every vote is validated. Fraudulent votes are invalidated.</p>
        </div>
      </div>
    </footer>
  );
}
