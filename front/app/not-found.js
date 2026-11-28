import Link from "next/link";

export default function NotFound() {
  return (
    <div className="bg-navy-radial flex min-h-screen flex-col items-center justify-center px-6 text-center text-white">
      <p className="font-display text-8xl font-extrabold text-gold-gradient">404</p>
      <h1 className="mt-4 font-display text-2xl font-bold">Page not found</h1>
      <p className="mt-2 max-w-md text-white/70">The page you are looking for doesn&apos;t exist or has been moved.</p>
      <Link href="/" className="mt-8 rounded-lg bg-gold-400 px-5 py-2.5 font-semibold text-navy-950 hover:bg-gold-300">Back to home</Link>
    </div>
  );
}
