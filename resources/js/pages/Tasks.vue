<script setup>
import { computed, ref, watch } from 'vue';
import { Download, Plus, Trash2, ListTodo, Circle, CircleCheck } from 'lucide-vue-next';
import { api, qs, downloadCSV } from '../lib/api';
import { dt, num, TASK_STATUS, TASK_PRIORITY } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import StatusChip from '../components/ui/StatusChip.vue';
import Select from '../components/ui/Select.vue';
import DateField from '../components/ui/DateField.vue';
import Modal from '../components/ui/Modal.vue';
import Field from '../components/ui/Field.vue';
import Pills from '../components/ui/Pills.vue';
import Empty from '../components/ui/Empty.vue';
import Loading from '../components/ui/Loading.vue';

const { user, can } = useAuth();

/* Mine first: this is a personal work list before it is a team one. */
const SCOPE_PILLS = [
  { value: 'me', label: 'Mine' },
  { value: '', label: 'Everyone' },
  { value: 'unassigned', label: 'Unassigned' },
];

/* The three columns a board is actually worked out of. Cancelled is a fourth
   status but not a fourth column — nobody plans out of it, so it only appears
   when the status filter goes looking for it. */
const BOARD = [
  { key: 'todo', label: 'To do' },
  { key: 'doing', label: 'In progress' },
  { key: 'done', label: 'Done' },
];

const STATUS_FIELD_OPTIONS = Object.entries(TASK_STATUS).map(([value, m]) => ({ value, label: m.label }));
const STATUS_FILTER_OPTIONS = [{ value: '', label: 'Any status' }, ...STATUS_FIELD_OPTIONS];
const PRIORITY_OPTIONS = Object.entries(TASK_PRIORITY).map(([value, m]) => ({ value, label: m.label }));

const data = ref(null);
const loading = ref(true);
const scope = ref('');
const status = ref('');
const query = ref('');
/* null = closed, 'new' = create, otherwise the task being edited. */
const editing = ref(null);
const busy = ref(false);

/* A board wants the whole list in front of it, not a page of it — 100 covers a
   working backlog, and the line under the board says so when it does not. */
const filters = computed(() => ({ assignee: scope.value, status: status.value, q: query.value, limit: 100 }));

function load() {
  loading.value = true;
  api
    .get('/tasks' + qs(filters.value))
    .then((d) => {
      data.value = d;
    })
    .catch((e) => toast.err(e.message))
    .finally(() => {
      loading.value = false;
    });
}

watch(filters, load, { immediate: true, deep: true });

async function act(fn, okMsg, { close = true } = {}) {
  busy.value = true;
  try {
    await fn();
    toast.ok(okMsg);
    if (close) editing.value = null;
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

/* Filtering by one status collapses the board to that column — including the
   cancelled one, which is the only way to see it. */
const columns = computed(() =>
  status.value ? [{ key: status.value, label: TASK_STATUS[status.value].label }] : BOARD,
);

const cards = (key) => (data.value?.items || []).filter((t) => t.status === key);

/* Header tallies come from the server, so a column is honest about how much it
   holds even when the page is only showing the first hundred. */
const countFor = (key) => data.value?.statusCounts?.[key] ?? cards(key).length;

const pillCounts = computed(() =>
  data.value ? { me: data.value.counts.mine, unassigned: data.value.counts.unassigned } : null,
);

const initial = (t) => (t.assignee_name || '?').trim().charAt(0).toUpperCase();

const emptyBody = computed(() =>
  scope.value === 'me'
    ? 'Nothing is assigned to you right now. Switch to Everyone to see what the rest of the team is working on.'
    : scope.value === 'unassigned'
      ? 'Every task on the board has someone on it.'
      : 'Follow-ups live here — chase a payout, call a vendor, fix a listing. Anything an alert flags can become one too.',
);

const exportCsv = () =>
  downloadCSV('/tasks/export' + qs({ assignee: scope.value, status: status.value, q: query.value }), 'tasks.csv')
    .catch((e) => toast.err(e.message));

/* ---- the assignee picker's roster ---- */
const team = ref([]);

const assigneeOptions = computed(() => [
  { value: '', label: 'Unassigned' },
  ...team.value.map((m) => ({ value: m.id, label: m.id === user.value?.id ? `${m.name} (you)` : m.name })),
]);

/* ---- create / edit modal ---- */
const blank = () => ({ title: '', notes: '', assignee_id: '', priority: 'normal', due_date: '', status: 'todo' });
const form = ref(blank());

watch(editing, (t) => {
  if (!t) return;

  form.value =
    t === 'new'
      ? blank()
      : {
          title: t.title || '',
          notes: t.notes || '',
          assignee_id: t.assignee_id || '',
          priority: t.priority || 'normal',
          due_date: t.due_date || '',
          status: t.status || 'todo',
        };

  // The roster barely changes; fetch it the first time a modal needs it.
  if (team.value.length === 0) {
    api
      .get('/workspace/team')
      .then((d) => {
        team.value = d.members.filter((m) => m.status !== 'disabled');
      })
      .catch(() => {});
  }
});

/* Blanks are sent as '' and the server reads them as "clear this", which is how
   a task gets unassigned or loses its due date. */
const payload = () => ({
  title: form.value.title,
  notes: form.value.notes,
  assignee_id: form.value.assignee_id,
  priority: form.value.priority,
  due_date: form.value.due_date,
  status: form.value.status,
});

const save = () =>
  editing.value === 'new'
    ? act(() => api.post('/tasks', payload()), 'Task created')
    : act(() => api.patch(`/tasks/${editing.value.id}`, payload()), 'Task saved');

function remove() {
  const t = editing.value;
  if (!window.confirm(`Delete "${t.title}"? This can't be undone.`)) return;
  act(() => api.del(`/tasks/${t.id}`), 'Task deleted');
}

/* The circle on a card is the whole point of a board: one click to finish, one
   click to put it back. */
const toggle = (t) =>
  act(
    () => api.patch(`/tasks/${t.id}`, { status: t.status === 'done' ? 'todo' : 'done' }),
    t.status === 'done' ? 'Back on the board' : 'Task done',
    { close: false },
  );
</script>

<template>
  <div>
    <PageHead
      eyebrow="Workspace"
      title="Tasks"
      sub="The follow-ups that keep money moving — chase a payout, call a vendor, fix a listing. Assign one and it stops living in someone's head."
    >
      <template #actions>
        <Button v-if="can('export_reports')" kind="ghost" :icon="Download" @click="exportCsv">Export</Button>
        <Button v-if="can('manage_tasks')" :icon="Plus" @click="editing = 'new'">New task</Button>
      </template>
    </PageHead>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <div class="flex items-center flex-wrap gap-2">
        <Pills
          :options="SCOPE_PILLS"
          :model-value="scope"
          :counts="pillCounts"
          @update:model-value="(v) => (scope = v)"
        />
        <Chip v-if="data?.counts?.overdue" tone="bad">{{ num(data.counts.overdue) }} overdue</Chip>
      </div>

      <div class="flex items-center gap-2">
        <Select
          class="!w-auto text-[13px]"
          :model-value="status"
          :options="STATUS_FILTER_OPTIONS"
          aria-label="Filter by status"
          @update:model-value="(v) => (status = v)"
        />
        <input
          class="field !w-48 text-[13px]"
          placeholder="Search tasks…"
          :value="query"
          @input="(e) => (query = e.target.value)"
        />
      </div>
    </div>

    <Loading v-if="loading && !data" />

    <Empty v-else-if="data && data.items.length === 0" :icon="ListTodo" title="Nothing on the board" :body="emptyBody">
      <template v-if="can('manage_tasks')" #action>
        <Button :icon="Plus" @click="editing = 'new'">New task</Button>
      </template>
    </Empty>

    <template v-else>
      <!-- A re-filter keeps the board on screen and dims it rather than blanking
           to a spinner, so the columns do not jump about under the cursor. -->
      <div
        :class="[
          'grid gap-4 transition',
          columns.length > 1 ? 'md:grid-cols-3' : 'max-w-md',
          loading ? 'opacity-60' : '',
        ]"
      >
        <!-- min-w-0: a grid item defaults to min-width:auto, so without this the
             column refuses to shrink below its widest card and the board scrolls
             sideways on a phone. -->
        <section v-for="col in columns" :key="col.key" class="card flex flex-col min-w-0">
          <header class="flex items-center justify-between px-3.5 py-2.5 border-b hairline">
            <span class="text-[12.5px] font-medium">{{ col.label }}</span>
            <span class="num text-[12px] text-sub">{{ num(countFor(col.key)) }}</span>
          </header>

          <div class="p-2.5 space-y-2">
            <article
              v-for="t in cards(col.key)"
              :key="t.id"
              class="rounded-lg border hairline p-3 cursor-pointer transition hover:border-teal/40"
              @click="editing = t"
            >
              <div class="flex items-start gap-2">
                <button
                  v-if="can('manage_tasks')"
                  class="mt-0.5 shrink-0 text-sub hover:text-teal-deep transition"
                  :title="t.status === 'done' ? 'Put it back on the board' : 'Mark done'"
                  :disabled="busy"
                  @click.stop="toggle(t)"
                >
                  <CircleCheck v-if="t.status === 'done'" :size="16" class="text-teal-deep" />
                  <Circle v-else :size="16" />
                </button>

                <div class="min-w-0 flex-1">
                  <p
                    :class="[
                      'text-[13px] font-medium break-words',
                      t.status === 'done' || t.status === 'cancelled' ? 'text-sub line-through' : '',
                    ]"
                  >
                    {{ t.title }}
                  </p>
                  <p v-if="t.notes" class="text-[11.5px] text-sub truncate mt-0.5">{{ t.notes }}</p>

                  <div class="flex items-center flex-wrap gap-1.5 mt-1.5">
                    <StatusChip :meta="TASK_PRIORITY" :value="t.priority" />
                    <Chip v-if="t.due_date" :tone="t.overdue ? 'bad' : 'mute'" class="num">{{ dt(t.due_date) }}</Chip>
                  </div>
                </div>

                <span
                  v-if="t.assignee_id"
                  class="w-6 h-6 rounded-full bg-teal-tint text-teal-deep grid place-items-center font-display font-semibold text-[11px] shrink-0"
                  :title="t.assignee_name || 'Assigned'"
                >
                  {{ initial(t) }}
                </span>
              </div>
            </article>

            <p v-if="cards(col.key).length === 0" class="text-[12px] text-sub text-center py-6">Nothing here</p>

            <button
              v-if="can('manage_tasks') && col.key === 'todo'"
              class="w-full text-left rounded-lg px-3 py-2 text-[12.5px] text-sub transition hover:text-ink hover:bg-ink/[.04]"
              @click="editing = 'new'"
            >
              + Add task
            </button>
          </div>
        </section>
      </div>

      <p v-if="data && data.total > data.items.length" class="text-[12px] text-sub mt-3">
        Showing the newest <span class="num">{{ num(data.items.length) }}</span> of {{ num(data.total) }} — narrow it
        with the filters above.
      </p>
    </template>

    <!-- create / edit modal -->
    <Modal
      v-if="editing"
      :open="!!editing"
      :title="editing === 'new' ? 'New task' : 'Edit task'"
      wide
      @close="editing = null"
    >
      <div class="space-y-4">
        <Field label="Task">
          <input v-model="form.title" class="field" placeholder="What needs doing?" autofocus />
        </Field>
        <Field label="Notes">
          <textarea v-model="form.notes" class="field" :rows="2" placeholder="Anything the person picking this up needs" />
        </Field>

        <div class="grid sm:grid-cols-2 gap-4">
          <Field label="Assign to">
            <Select v-model="form.assignee_id" :options="assigneeOptions" />
          </Field>
          <Field label="Priority">
            <Select v-model="form.priority" :options="PRIORITY_OPTIONS" />
          </Field>
          <Field label="Due date">
            <DateField v-model="form.due_date" class="field num" />
          </Field>
          <Field label="Status">
            <Select v-model="form.status" :options="STATUS_FIELD_OPTIONS" />
          </Field>
        </div>
      </div>

      <div class="flex items-center justify-between gap-2 mt-5">
        <Button
          v-if="editing !== 'new' && can('manage_tasks')"
          kind="danger"
          size="sm"
          :icon="Trash2"
          :busy="busy"
          @click="remove"
        >
          Delete
        </Button>
        <span v-else />

        <div class="flex items-center gap-2">
          <Button kind="ghost" @click="editing = null">Cancel</Button>
          <Button v-if="can('manage_tasks')" :busy="busy" :disabled="!form.title.trim()" @click="save">
            {{ editing === 'new' ? 'Create task' : 'Save changes' }}
          </Button>
        </div>
      </div>
    </Modal>
  </div>
</template>
