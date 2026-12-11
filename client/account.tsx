import { useEffect, useState, useSyncExternalStore, type MouseEvent } from 'react';
import { createRoot } from 'react-dom/client';
import {
  AccountLinksProvider, ActivationJourney, createAccountSession, discardActivationFragment,
  LoginPage, PasswordChangePage, ResetCompletionJourney, ResetRequestJourney,
  discardResetFragment, takeActivation, takeReset, useAccountSession, useAuthority,
  type AccountSession, type ApiConfiguration, type ResolveAccountLink,
} from '@fight-systems/react-foundation/account';
import { BrandProvider, Button, ShellLayout } from '@fight-systems/react-foundation/controls';
import '@fight-systems/react-foundation/styles.css';
import './brand.css';

const screens = ['/login', '/activate', '/account', '/account/password', '/reset-password', '/reset-password/complete'] as const;
type Screen = (typeof screens)[number];
const isScreen = (path: string | null): path is Screen => screens.some((screen) => screen === path);
const isPublicJourney = (screen: Screen) => screen === '/activate' || screen.startsWith('/reset-password');
const readScreen = (): Screen => isScreen(window.location.pathname) ? window.location.pathname : '/login';

const resolve: ResolveAccountLink = (destination) => {
  if (destination === 'home') return { href: '/', requirements: [] };
  if (destination === 'account') return { href: '/account', requirements: [{ kind: 'authenticated' }] };
  if (destination === 'signIn') return { href: '/login', requirements: [{ kind: 'public' }] };
  if (destination === 'requestReset') return { href: '/reset-password', requirements: [{ kind: 'public' }] };
  return null;
};

const activation = takeActivation(window);
const reset = takeReset(window);
const brand = { name: 'Fight CodeIgniter Starter' };

function Account({ session, screen, navigate }: {
  session: AccountSession;
  screen: Screen;
  navigate: (to: Screen, replace?: boolean) => void;
}) {
  const authority = useAuthority(session.authority);
  const continuity = useSyncExternalStore(session.coordinator.subscribe, session.coordinator.getSnapshot);
  const [signingOut, setSigningOut] = useState(false);

  if (screen === '/login') {
    if (continuity.status === 'restoring' || continuity.status === 'logout') {
      return <p role="status">Checking session…</p>;
    }
    return <>
      {continuity.signOutUnconfirmed && <p role="alert">Sign-out was not confirmed by the server.</p>}
      <LoginPage service={session.coordinator} schemas={session.schemas} onAuthenticated={() => navigate('/account')} />
    </>;
  }
  if (authority.status === 'anonymous' || authority.status === 'terminal') {
    return <p role="status">{continuity.passwordChanged ? 'Password changed. Sign in again.' : 'Sign in to view your account.'}</p>;
  }
  if (authority.status === 'error' || authority.status === 'refresh-failed') {
    return <>
      <p role="alert">Your session could not be checked.</p>
      <Button onClick={() => void (session.authority.canRetry() ? session.authority.load() : session.coordinator.restore())}>
        Check session
      </Button>
    </>;
  }
  if (authority.status !== 'authenticated') return <p role="status">Checking session…</p>;

  async function signOut() {
    setSigningOut(true);
    try {
      await session.coordinator.logout();
      navigate('/login', true);
    } finally {
      setSigningOut(false);
    }
  }

  if (screen === '/account/password') {
    return <PasswordChangePage service={session.passwordChange} schemas={session.schemas} />;
  }
  return <section aria-labelledby="account-title">
    <h1 id="account-title">Your account</h1>
    <p>{authority.principal.email}</p>
    <p><a href="/account/password">Change password</a></p>
    <Button busy={signingOut} onClick={() => void signOut()}>Sign out</Button>
  </section>;
}

function SessionScreens({ runtime, screen, navigate }: {
  runtime: ApiConfiguration;
  screen: Screen;
  navigate: (to: Screen, replace?: boolean) => void;
}) {
  const { session, retired } = useAccountSession(() => createAccountSession(runtime, () => ({
    clear() {}, dispose() {},
  })));
  if (isPublicJourney(screen)) return null;
  if (retired) return <p role="status">Reload this page to start a new session check.</p>;
  if (!session) return <p role="status">Checking session…</p>;
  return <Account session={session} screen={screen} navigate={navigate} />;
}

function App({ runtime }: { runtime: ApiConfiguration }) {
  const [screen, setScreen] = useState(readScreen);
  const [sessionStarted, setSessionStarted] = useState(() => !isPublicJourney(readScreen()));

  function show(path: Screen) {
    if (path !== '/reset-password/complete') reset.clear();
    if (!isPublicJourney(path)) setSessionStarted(true);
    setScreen(path);
  }

  useEffect(() => {
    const onHistory = () => {
      if (discardActivationFragment(window, window.location, window.history)) {
        activation.clear();
        window.dispatchEvent(new Event('fight:activation-retired'));
      }
      if (discardResetFragment(window, window.location, window.history)) reset.clear();
      show(readScreen());
    };
    window.addEventListener('popstate', onHistory);
    window.addEventListener('hashchange', onHistory);
    return () => {
      window.removeEventListener('popstate', onHistory);
      window.removeEventListener('hashchange', onHistory);
    };
  }, []);

  function navigate(to: Screen, replace = false) {
    if (window.location.pathname !== to) {
      if (replace) window.history.replaceState(null, '', to);
      else window.history.pushState(null, '', to);
      show(to);
    }
  }

  function follow(event: MouseEvent<HTMLDivElement>) {
    if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!link || link.hasAttribute('target') || link.hasAttribute('download')) return;
    const href = link.getAttribute('href');
    if (!isScreen(href)) return;
    event.preventDefault();
    navigate(href);
  }

  return <BrandProvider brand={brand}>
    <AccountLinksProvider resolve={resolve}>
      <ShellLayout publicJourney={isPublicJourney(screen)}>
        <div className="container py-4" onClick={follow}>
          <nav aria-label="Account" className="d-flex flex-wrap gap-3 mb-4">
            <a href="/login" aria-current={screen === '/login' ? 'page' : undefined}>Sign in</a>
            <a href="/account" aria-current={screen === '/account' ? 'page' : undefined}>Account</a>
          </nav>
          {screen === '/activate' && <ActivationJourney runtime={runtime} credential={activation} />}
          {screen === '/reset-password' && <ResetRequestJourney runtime={runtime} />}
          {screen === '/reset-password/complete' && <ResetCompletionJourney runtime={runtime} credential={reset} />}
          {sessionStarted && <SessionScreens runtime={runtime} screen={screen} navigate={navigate} />}
        </div>
      </ShellLayout>
    </AccountLinksProvider>
  </BrandProvider>;
}

const root = document.getElementById('account-root');
if (root?.dataset.schemaVersion === '2' && root.dataset.apiBasePath === '/api/v1' && window.isSecureContext
    && window.location.protocol === 'https:') {
  createRoot(root).render(<App runtime={{ schemaVersion: 2, apiBasePath: '/api/v1' }} />);
}
