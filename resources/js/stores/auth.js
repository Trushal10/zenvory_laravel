import { computed, reactive, readonly, ref } from 'vue';
import { api, getToken, setToken } from '../lib/api';

/**
 * The session store — the Composition-API equivalent of AuthProvider/useAuth.
 *
 * React held this in a Context because that was the only way to share state
 * down a tree. Vue's reactivity is not tied to the component tree, so the state
 * lives in module scope and `useAuth()` simply hands it out. Nothing needs a
 * provider component, and every consumer sees the same reactive object.
 */

const state = reactive({
  user: null,
  workspace: null,
  // Booting is only true when there is a token to resolve; a signed-out visitor
  // must not be held on a spinner while nothing is being fetched.
  booting: !!getToken(),
});

/** Guards against two /auth/me calls racing on a fast double mount. */
const restoring = ref(false);

export function applySession({ token, user, workspace }) {
  if (token) setToken(token);
  state.user = user;
  state.workspace = workspace;
}

export function signOut() {
  setToken(null);
  state.user = null;
  state.workspace = null;
}

export function setWorkspace(workspace) {
  state.workspace = workspace;
}

export function setUser(user) {
  state.user = user;
}

/** Does the signed-in user hold this permission? Mirrors the server matrix. */
export function can(perm) {
  return state.user?.permissions?.includes(perm) ?? false;
}

/**
 * Resolve the stored token into a session. Called once from app.js before the
 * router mounts, so the first render already knows whether anyone is signed in
 * and no guarded route ever flashes the wrong screen.
 */
export async function restoreSession() {
  if (!getToken()) {
    state.booting = false;
    return;
  }
  if (restoring.value) return;
  restoring.value = true;

  try {
    applySession(await api.get('/auth/me'));
  } catch {
    // A 401 has already cleared the token inside the api client.
    setToken(null);
  } finally {
    restoring.value = false;
    state.booting = false;
  }
}

/* A 401 anywhere in the app clears the session. The api client dispatches this
   event rather than importing the store, which keeps lib/api.js free of any
   framework dependency — it is the same file the React build used. */
if (typeof window !== 'undefined') {
  window.addEventListener('zv:signout', signOut);
}

export function useAuth() {
  return {
    // readonly() so a component cannot assign to session state by accident;
    // every mutation goes through the actions above.
    state: readonly(state),
    user: computed(() => state.user),
    workspace: computed(() => state.workspace),
    booting: computed(() => state.booting),
    can,
    applySession,
    signOut,
    setWorkspace,
    setUser,
    restoreSession,
  };
}
