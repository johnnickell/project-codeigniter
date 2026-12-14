import { useEffect, useState, useSyncExternalStore, type MouseEvent } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Link, NavLink, matchRoutes, useLocation, useNavigate, useRoutes } from 'react-router';
import {
  AccountLinksProvider, ActivationJourney, createAccountSession, discardActivationFragment,
  LoginPage, OwnedSessionsPage, PasswordChangePage, ResetCompletionJourney, ResetRequestJourney,
  UserDetail, UsersPage, discardResetFragment, takeActivation, takeReset, useAccountSession, useAuthority,
  type AccountSession, type AdministrationNotice, type ApiConfiguration, type ResolveAccountLink,
} from '@fight-systems/react-foundation/account';
import { BrandProvider, Button, ShellLayout } from '@fight-systems/react-foundation/controls';
import '@fight-systems/react-foundation/styles.css';
import './brand.css';

type SessionScreen = 'login' | 'account' | 'changePassword' | 'sessions' | 'users' | 'userDetail';
const usersPath = '/admin/users';
const userRead = [{ kind: 'authenticated' }, { kind: 'permissions', all: ['READ_USERS'] }] as const;

const resolve: ResolveAccountLink = (destination) => {
  if (destination === 'home') return { href: '/', requirements: [] };
  if (destination === 'account') return { href: '/account', requirements: [{ kind: 'authenticated' }] };
  if (destination === 'signIn') return { href: '/login', requirements: [{ kind: 'public' }] };
  if (destination === 'requestReset') return { href: '/reset-password', requirements: [{ kind: 'public' }] };
  if (destination === 'users') return { href: usersPath, requirements: userRead };
  return null;
};

const activation = takeActivation(window);
const reset = takeReset(window);
const brand = { name: 'Fight CodeIgniter Starter' };

function Account({ session, screen, userId }: { session: AccountSession; screen: SessionScreen; userId?: string }) {
  const navigate = useNavigate();
  const authority = useAuthority(session.authority);
  const continuity = useSyncExternalStore(session.coordinator.subscribe, session.coordinator.getSnapshot);
  const [signingOut, setSigningOut] = useState(false);

  if (screen === 'login') {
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
  if (screen === 'users' || screen === 'userDetail') {
    if (authority.status === 'authenticated' && !authority.principal.permissions.includes('READ_USERS')) {
      return <p role="alert">Users access denied.</p>;
    }
    return userId ? <UserDetails key={userId} session={session} userId={userId} />
      : <UsersPage service={session.users} cache={session.authority}
        detailHref={(id) => `${usersPath}/${id}${window.location.search}`} />;
  }
  if (authority.status !== 'authenticated') return <p role="status">Checking session…</p>;

  async function signOut() {
    setSigningOut(true);
    try {
      await session.coordinator.logout();
      navigate('/login', { replace: true });
    } finally {
      setSigningOut(false);
    }
  }

  if (screen === 'changePassword') {
    return <PasswordChangePage service={session.passwordChange} schemas={session.schemas} />;
  }
  if (screen === 'sessions') {
    if (!authority.principal.permissions.includes('READ_OWN_SESSIONS')) return <p role="alert">Sessions access denied.</p>;
    return <OwnedSessionsPage service={session.sessions} cache={session.authority} logout={() => {
      if (!signingOut) void signOut();
    }} />;
  }
  return <section aria-labelledby="account-title">
    <h1 id="account-title">Your account</h1>
    <p>{authority.principal.email}</p>
    <p><Link to="/account/password">Change password</Link></p>
    {authority.principal.permissions.includes('READ_OWN_SESSIONS') && <p><Link to="/account/sessions">Active sessions</Link></p>}
    {authority.principal.permissions.includes('READ_USERS') && <p><Link to={usersPath}>Users</Link></p>}
    <Button busy={signingOut} onClick={() => void signOut()}>Sign out</Button>
  </section>;
}

function UserDetails({ session, userId }: { session: AccountSession; userId: string }) {
  const [outcome, setOutcome] = useState<{ notice: AdministrationNotice; current: () => boolean }>();
  const backHref = usersPath + window.location.search;
  const navigate = useNavigate();
  return <UserDetail userId={userId} service={session.users} cache={session.authority}
    administration={session.userAdministration} backHref={backHref} onBack={() => navigate(backHref)}
    notice={outcome?.current() ? outcome.notice : undefined}
    onOutcome={(notice) => setOutcome({ notice, current: session.authority.captureAuthenticationContext() })} />;
}

function SessionScreens({ runtime, screen, userId }: {
  runtime: ApiConfiguration; screen?: SessionScreen; userId?: string;
}) {
  const { session, retired } = useAccountSession(() => createAccountSession(runtime, () => ({
    clear() {}, dispose() {},
  })));
  if (!screen) return null;
  if (retired) return <p role="status">Reload this page to start a new session check.</p>;
  if (!session) return <p role="status">Checking session…</p>;
  return <Account session={session} screen={screen} userId={userId} />;
}

function App({ runtime }: { runtime: ApiConfiguration }) {
  const location = useLocation();
  const navigate = useNavigate();
  const routes: { path: string; screen?: SessionScreen; publicJourney?: boolean; element: React.ReactElement | null }[] = [
    { path: '/login', screen: 'login', element: null },
    { path: '/account', screen: 'account', element: null },
    { path: '/account/password', screen: 'changePassword', element: null },
    { path: '/account/sessions', screen: 'sessions', element: null },
    { path: usersPath, screen: 'users', element: null },
    { path: `${usersPath}/:userId`, screen: 'userDetail', element: null },
    { path: '/activate', publicJourney: true, element: <ActivationJourney runtime={runtime} credential={activation} /> },
    { path: '/reset-password', publicJourney: true, element: <ResetRequestJourney runtime={runtime} /> },
    { path: '/reset-password/complete', publicJourney: true, element: <ResetCompletionJourney runtime={runtime} credential={reset} /> },
    { path: '*', element: <h1>Page not found</h1> },
  ];
  const match = matchRoutes(routes, location)?.[0];
  const route = match?.route;
  const page = useRoutes(routes);
  const screen = route?.screen;
  const [sessionStarted, setSessionStarted] = useState(Boolean(screen));
  if (screen && !sessionStarted) setSessionStarted(true);

  useEffect(() => {
    if (location.pathname !== '/reset-password/complete') reset.clear();
  }, [location.pathname]);

  useEffect(() => {
    // Keep React Router's current entry metadata when the credential owner retires a fragment.
    const history = { replaceState: (_: unknown, title: string, url?: string | URL | null) =>
      window.history.replaceState(window.history.state, title, url) };
    const onHistory = () => {
      if (discardActivationFragment(window, window.location, history)) {
        activation.clear();
        window.dispatchEvent(new Event('fight:activation-retired'));
      }
      if (discardResetFragment(window, window.location, history)) reset.clear();
    };
    window.addEventListener('popstate', onHistory, true);
    window.addEventListener('hashchange', onHistory, true);
    return () => {
      window.removeEventListener('popstate', onHistory, true);
      window.removeEventListener('hashchange', onHistory, true);
    };
  }, []);

  function follow(event: MouseEvent<HTMLDivElement>) {
    if (event.defaultPrevented || event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!link || link.hasAttribute('target') || link.hasAttribute('download') || link.hasAttribute('data-reload-application')) return;
    const href = link.getAttribute('href');
    // The shared journeys emit ordinary anchors; keep recognized host routes in the same session.
    if (!href?.startsWith('/') || href.startsWith('//') || matchRoutes(routes, href)?.[0]?.route.path === '*') return;
    event.preventDefault();
    if (href !== `${window.location.pathname}${window.location.search}${window.location.hash}`) navigate(href);
  }

  return <BrandProvider brand={brand}>
    <AccountLinksProvider resolve={resolve}>
      <ShellLayout publicJourney={route?.publicJourney === true}>
        <div className="container py-4" onClick={follow}>
          <nav aria-label="Account" className="d-flex flex-wrap gap-3 mb-4">
            <NavLink to="/login" end>Sign in</NavLink>
            <NavLink to="/account" end>Account</NavLink>
          </nav>
          {page}
          {sessionStarted && <SessionScreens runtime={runtime} screen={screen} userId={match?.params.userId} />}
        </div>
      </ShellLayout>
    </AccountLinksProvider>
  </BrandProvider>;
}

const root = document.getElementById('account-root');
if (root?.dataset.schemaVersion === '2' && root.dataset.apiBasePath === '/api/v1' && window.isSecureContext
    && window.location.protocol === 'https:') {
  createRoot(root).render(<BrowserRouter><App runtime={{ schemaVersion: 2, apiBasePath: '/api/v1' }} /></BrowserRouter>);
}
