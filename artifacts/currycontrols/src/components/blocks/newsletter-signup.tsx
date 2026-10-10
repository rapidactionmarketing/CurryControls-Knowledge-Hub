import { FormEvent, useState } from 'react';
import { ArrowRight, CheckCircle2, Mail } from 'lucide-react';
import { trackNewsletterSignup } from '@/lib/analytics';

type Status = 'idle' | 'submitting' | 'success' | 'error';

export function NewsletterSignup() {
  const [email, setEmail] = useState('');
  const [status, setStatus] = useState<Status>('idle');
  const [message, setMessage] = useState('');

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setStatus('submitting');
    setMessage('');

    try {
      const response = await fetch('/newsletter-signup.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email }),
      });
      const result = (await response.json().catch(() => null)) as { message?: string } | null;
      if (!response.ok) throw new Error(result?.message || 'The signup could not be completed.');

      trackNewsletterSignup('footer', window.location.pathname);
      setStatus('success');
      setMessage(result?.message || 'You’re on the list.');
      setEmail('');
    } catch (error) {
      setStatus('error');
      setMessage(error instanceof Error ? error.message : 'The signup could not be completed.');
    }
  }

  if (status === 'success') {
    return (
      <div className="mt-5 rounded border border-white/20 bg-white/8 p-4" data-testid="newsletter-success">
        <div className="flex items-start gap-2.5 text-white">
          <CheckCircle2 size={17} className="mt-0.5 shrink-0 text-[hsl(var(--accent-blue))]" aria-hidden="true" />
          <div>
            <div className="font-semibold">Check your inbox.</div>
            <p className="mt-1 text-[0.78rem] leading-5 text-white/65">{message}</p>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="mt-5 rounded border border-white/15 bg-white/5 p-4" data-testid="newsletter-signup">
      <div className="flex items-center gap-2 text-white">
        <Mail size={15} aria-hidden="true" />
        <h2 className="text-[0.78rem] font-bold uppercase tracking-[0.1em]">Technical updates</h2>
      </div>
      <p className="mt-1.5 text-[0.78rem] leading-5 text-white/65">
        Occasional controls, automation, and troubleshooting notes. No advertising list.
      </p>
      <form className="mt-3 flex flex-col gap-2 sm:flex-row" onSubmit={submit}>
        <label className="sr-only" htmlFor="newsletter-email">
          Email address
        </label>
        <input
          id="newsletter-email"
          type="email"
          required
          autoComplete="email"
          value={email}
          onChange={(event) => setEmail(event.target.value)}
          placeholder="you@example.com"
          className="min-w-0 flex-1 rounded border border-white/20 bg-white px-3 py-2 text-[0.82rem] text-[hsl(var(--ink))] outline-none placeholder:text-[hsl(var(--ink-2))] focus:border-[hsl(var(--accent-blue))] focus:ring-2 focus:ring-[hsl(var(--accent-blue))]/40"
          disabled={status === 'submitting'}
        />
        <button
          type="submit"
          disabled={status === 'submitting'}
          className="inline-flex items-center justify-center gap-1.5 rounded bg-white px-3.5 py-2 text-[0.78rem] font-semibold text-[hsl(var(--navy))] hover:bg-white/90 disabled:cursor-wait disabled:opacity-60"
        >
          {status === 'submitting' ? 'Joining…' : 'Join list'}
          <ArrowRight size={14} aria-hidden="true" />
        </button>
      </form>
      {status === 'error' && (
        <p className="mt-2 text-[0.75rem] text-[#ffd0c7]" role="alert">
          {message}
        </p>
      )}
      <p className="mt-2 text-[0.68rem] leading-4 text-white/45">
        Your email is used only for CurryControls updates. It stays inactive until you confirm it,
        and every update includes a one-click unsubscribe link.
      </p>
    </div>
  );
}