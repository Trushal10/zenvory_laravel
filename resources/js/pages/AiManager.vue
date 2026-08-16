<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import {
  Sparkles,
  Send,
  Plus,
  Trash2,
  MessageSquare,
  PanelLeft,
  Eye,
  Lock,
  AlertTriangle,
  RefreshCw,
} from 'lucide-vue-next';
import { api, qs } from '../lib/api';
import { ago } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Loading from '../components/ui/Loading.vue';
import Empty from '../components/ui/Empty.vue';

const { can } = useAuth();

/* Openers for an empty thread. They fill the composer and send in one click,
   so a seller who has never used this never has to guess what it can answer. */
const SUGGESTIONS = [
  'Which SKUs are losing me money?',
  'What should I restock?',
  'How are my returns trending?',
];

const threads = ref([]);
const threadsLoading = ref(true);
const activeId = ref(null);
const thread = ref(null);
const messages = ref([]);
const loadingThread = ref(false);

/* Held as state, not just a toast: a failed load leaves an empty rail and an
   empty transcript, which look exactly like "no chats yet" and "ask me
   something" — the seller would never know the request failed, and the toast
   is gone in four seconds with nothing to retry from. */
const threadsError = ref('');
const threadError = ref('');
const draft = ref('');
const sending = ref(false);
const deleting = ref(null);
const showThreads = ref(false);
const openSnapshots = ref({});
const scroller = ref(null);

/* Set by send() when the transcript on screen is already the fresh one, so the
   activeId watcher does not immediately re-fetch what we just rendered. */
const adopted = ref(false);

const filters = computed(() => ({ thread_id: activeId.value }));

function loadThread() {
  if (adopted.value) {
    adopted.value = false;
    return;
  }
  if (!activeId.value) {
    thread.value = null;
    messages.value = [];
    threadError.value = '';
    return;
  }

  loadingThread.value = true;
  threadError.value = '';
  api
    .get(`/ai/threads/${activeId.value}`)
    .then((d) => {
      thread.value = d.thread;
      messages.value = d.messages;
      scrollToEnd();
    })
    .catch((e) => {
      threadError.value = e.message;
      toast.err(e.message);
      thread.value = null;
      messages.value = [];
    })
    .finally(() => {
      loadingThread.value = false;
    });
}

watch(filters, loadThread, { immediate: true, deep: true });

function loadThreads() {
  threadsLoading.value = true;
  threadsError.value = '';
  api
    .get('/ai/threads' + qs({ limit: 50 }))
    .then((d) => {
      threads.value = d.items;
    })
    .catch((e) => {
      threadsError.value = e.message;
      toast.err(e.message);
    })
    .finally(() => {
      threadsLoading.value = false;
    });
}

// The sidebar has no filters of its own, so it loads once and after each change.
if (can('use_ai')) loadThreads();

async function scrollToEnd() {
  await nextTick();
  const el = scroller.value;
  if (el) el.scrollTop = el.scrollHeight;
}

async function send(text) {
  const question = (text ?? draft.value).trim();
  if (!question || sending.value) return;

  /* The conversation this question belongs to. The seller can pick another chat
     while the answer is in flight, and by then `messages` holds a different
     transcript — writing into it would file the answer under the wrong thread,
     and splicing on a stale index would delete somebody else's turn. */
  const askedIn = activeId.value;

  sending.value = true;
  draft.value = '';

  /* Show the question straight away — waiting on the round trip would leave the
     composer empty with nothing on screen to show the click registered. */
  const pending = { id: `pending-${Date.now()}`, role: 'user', content: question, snapshot: null, created_at: null };
  messages.value.push(pending);
  scrollToEnd();

  try {
    const d = await api.post('/ai/ask', { question, thread_id: askedIn || undefined });

    // Moved on while we waited: the answer is already saved, and it will be
    // there when this conversation is opened again. Just refresh the rail.
    if (activeId.value !== askedIn) {
      loadThreads();
      return;
    }

    // The response carries the answer only — the question stays on screen as it
    // was typed, and both turns are re-read from the server on the next open.
    thread.value = d.thread;
    messages.value.push(d.message);

    if (activeId.value !== d.thread.id) {
      adopted.value = true; // first answer in a new thread; the transcript is already correct
      activeId.value = d.thread.id;
    }

    loadThreads();
    scrollToEnd();
  } catch (e) {
    toast.err(e.message);
    if (activeId.value !== askedIn) return;

    // Give the question back so it can be retried rather than retyped.
    const i = messages.value.indexOf(pending);
    if (i !== -1) messages.value.splice(i, 1);
    draft.value = question;
  } finally {
    sending.value = false;
  }
}

function startNew() {
  activeId.value = null;
  draft.value = '';
  showThreads.value = false;
}

function pick(t) {
  activeId.value = t.id;
  showThreads.value = false;
}

async function remove(t) {
  deleting.value = t.id;
  try {
    await api.del(`/ai/threads/${t.id}`);
    toast.ok('Conversation deleted');
    if (activeId.value === t.id) activeId.value = null;
    loadThreads();
  } catch (e) {
    toast.err(e.message);
  } finally {
    deleting.value = null;
  }
}

const toggleSnapshot = (id) => {
  openSnapshots.value = { ...openSnapshots.value, [id]: !openSnapshots.value[id] };
};

const snapshotJson = (m) => JSON.stringify(m.snapshot, null, 2);

const canSend = computed(() => draft.value.trim().length > 0);
</script>

<template>
  <div>
    <PageHead
      eyebrow="Overview"
      title="AI manager"
      sub="Ask about your own numbers. Every answer is built from your orders, stock and claims — and shows the figures it used."
    >
      <template #actions>
        <Button
          v-if="can('use_ai')"
          kind="ghost"
          size="sm"
          class="md:hidden"
          :icon="PanelLeft"
          @click="showThreads = !showThreads"
        >
          Chats
        </Button>
        <Button v-if="can('use_ai')" :icon="Plus" @click="startNew">New chat</Button>
      </template>
    </PageHead>

    <Empty
      v-if="!can('use_ai')"
      :icon="Lock"
      title="The AI manager isn't part of your role"
      body="Ask an owner or an admin to give you AI access, and you'll be able to question your numbers here."
    />

    <div v-else class="grid md:grid-cols-[220px_1fr] gap-4">
      <!-- thread list: a drawer below md, a rail from md up -->
      <aside :class="['md:block', showThreads ? 'block' : 'hidden']">
        <div class="card p-2">
          <Loading v-if="threadsLoading" label="Loading chats" />

          <!-- The rail failed to load. Without this it would read "No chats yet"
               and quietly lose every saved conversation. -->
          <Empty
            v-else-if="threadsError"
            :icon="AlertTriangle"
            title="Couldn't load chats"
            :body="threadsError"
          >
            <template #action>
              <Button kind="soft" size="sm" :icon="RefreshCw" :busy="threadsLoading" @click="loadThreads">
                Try again
              </Button>
            </template>
          </Empty>

          <Empty
            v-else-if="threads.length === 0"
            :icon="MessageSquare"
            title="No chats yet"
            body="Your questions are saved here so you can come back to an answer."
          />

          <div v-else class="flex flex-col gap-0.5">
            <div
              v-for="t in threads"
              :key="t.id"
              :class="[
                'group flex items-center gap-1 rounded-lg px-2 py-1.5 cursor-pointer transition',
                t.id === activeId ? 'bg-teal-tint' : 'hover:bg-ink/[.05]',
              ]"
              @click="pick(t)"
            >
              <div class="min-w-0 flex-1">
                <p :class="['text-[12.5px] truncate', t.id === activeId ? 'text-teal-deep font-medium' : '']">
                  {{ t.title }}
                </p>
                <p class="text-[11px] text-sub">{{ ago(t.updated_at) }}</p>
              </div>
              <Button
                kind="bare"
                size="sm"
                :icon="Trash2"
                :busy="deleting === t.id"
                title="Delete conversation"
                class="md:opacity-0 md:group-hover:opacity-100 focus-visible:opacity-100"
                @click.stop="remove(t)"
              />
            </div>
          </div>
        </div>
      </aside>

      <!-- conversation -->
      <section class="card flex flex-col overflow-hidden">
        <div ref="scroller" class="flex-1 overflow-y-auto scroll-slim p-4 min-h-[320px] max-h-[58vh]">
          <Loading v-if="loadingThread" label="Opening chat" />

          <!-- The transcript failed to load. Without this the seller sees the
               opening screen and assumes the conversation was empty. -->
          <Empty
            v-else-if="threadError"
            :icon="AlertTriangle"
            title="Couldn't open this conversation"
            :body="threadError"
          >
            <template #action>
              <Button kind="soft" :icon="RefreshCw" :busy="loadingThread" @click="loadThread">Try again</Button>
            </template>
          </Empty>

          <div v-else-if="messages.length === 0" class="py-2">
            <Empty
              :icon="Sparkles"
              title="Ask about your numbers"
              body="I read your last 30 days of orders, your stock levels and your open claims — nothing else."
            />
            <div class="flex flex-wrap justify-center gap-2 mt-1">
              <Button
                v-for="s in SUGGESTIONS"
                :key="s"
                kind="soft"
                size="sm"
                :disabled="sending"
                @click="send(s)"
              >
                {{ s }}
              </Button>
            </div>
          </div>

          <div v-else class="flex flex-col gap-3">
            <template v-for="m in messages" :key="m.id">
              <!-- the seller, right-aligned in a tint -->
              <div v-if="m.role === 'user'" class="flex justify-end">
                <div class="max-w-[85%] rounded-xl2 bg-teal-tint text-ink px-3.5 py-2.5 text-[13.5px] whitespace-pre-wrap">
                  {{ m.content }}
                </div>
              </div>

              <!-- the manager, left-aligned in a card -->
              <div v-else class="max-w-[92%]">
                <div class="rounded-xl2 border hairline bg-paper px-3.5 py-2.5">
                  <p class="text-[13.5px] whitespace-pre-wrap">{{ m.content }}</p>

                  <template v-if="m.snapshot">
                    <button
                      class="mt-2 inline-flex items-center gap-1 text-[11.5px] text-sub hover:text-ink"
                      @click="toggleSnapshot(m.id)"
                    >
                      <Eye :size="13" />
                      {{ openSnapshots[m.id] ? 'Hide what it sees' : 'What it sees' }}
                    </button>

                    <!-- the audit trail: the stored snapshot, exactly as saved -->
                    <pre
                      v-if="openSnapshots[m.id]"
                      class="mt-2 rounded-lg border hairline bg-card p-3 num text-[11.5px] scroll-slim overflow-x-auto max-h-72 overflow-y-auto"
                      >{{ snapshotJson(m) }}</pre
                    >
                  </template>
                </div>
              </div>
            </template>

            <div v-if="sending" class="text-[12px] text-sub pulse-dot">Reading your numbers…</div>
          </div>
        </div>

        <!-- composer -->
        <div class="border-t hairline p-3">
          <div class="flex items-end gap-2">
            <textarea
              v-model="draft"
              class="field resize-none text-[13.5px]"
              :rows="2"
              placeholder="Ask about profit, returns, stock, claims… (Enter to send, Shift+Enter for a new line)"
              @keydown.enter.exact.prevent="send()"
            />
            <Button :icon="Send" :busy="sending" :disabled="!canSend" @click="send()">Send</Button>
          </div>
          <p class="text-[11.5px] text-sub mt-1.5">
            Answers come from your last 30 days of orders, stock and claims. Open “What it sees” to check the figures.
          </p>
        </div>
      </section>
    </div>
  </div>
</template>
