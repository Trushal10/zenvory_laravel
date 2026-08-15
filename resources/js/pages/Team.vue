<script setup>
import { computed, ref, watch } from 'vue';
import { UserPlus, Copy, ShieldOff, ShieldCheck, Trash2, Users } from 'lucide-vue-next';
import { api } from '../lib/api';
import { ago, ROLES } from '../lib/format';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import PageHead from '../components/PageHead.vue';
import Button from '../components/ui/Button.vue';
import Chip from '../components/ui/Chip.vue';
import Select from '../components/ui/Select.vue';
import Modal from '../components/ui/Modal.vue';
import Field from '../components/ui/Field.vue';
import Empty from '../components/ui/Empty.vue';
import Loading from '../components/ui/Loading.vue';

const { user, workspace, can } = useAuth();

const ROLE_TONE = { owner: 'good', admin: 'info', manager: 'warn', staff: 'mute', viewer: 'mute' };
const ASSIGNABLE = ['admin', 'manager', 'staff', 'viewer'];

const members = ref(null);
const inviting = ref(false);
const inviteLink = ref(null);
const busy = ref(false);

const manage = computed(() => can('manage_team'));
const canGrantAdmin = computed(() => user.value?.role === 'owner');

const seats = computed(() => workspace.value?.plan_info?.seats);
const activeSeats = computed(() => members.value?.filter((m) => m.status !== 'disabled').length ?? 0);

function load() {
  api
    .get('/workspace/team')
    .then((d) => {
      members.value = d.members;
    })
    .catch((e) => toast.err(e.message));
}

load();

async function act(fn, okMsg) {
  busy.value = true;
  try {
    await fn();
    toast.ok(okMsg);
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

async function invite() {
  busy.value = true;
  try {
    const res = await api.post('/workspace/team/invite', inviteForm.value);
    inviting.value = false;
    inviteLink.value = `${window.location.origin}${res.invite_link}`;
    load();
  } catch (e) {
    toast.err(e.message);
  } finally {
    busy.value = false;
  }
}

const initials = (m) =>
  (m.name || '?')
    .split(' ')
    .map((w) => w[0])
    .slice(0, 2)
    .join('')
    .toUpperCase();

const isSelf = (m) => m.id === user.value?.id;

const roleOptions = computed(() =>
  ASSIGNABLE.map((r) => ({
    value: r,
    label: `${ROLES[r].label}${r === 'admin' && !canGrantAdmin.value ? ' (owner only)' : ''}`,
    disabled: r === 'admin' && !canGrantAdmin.value,
  })),
);

function copyLink() {
  navigator.clipboard?.writeText(inviteLink.value).then(() => toast.ok('Link copied'));
}

/* ---- invite modal ---- */
const inviteForm = ref({ name: '', email: '', role: 'staff' });

watch(inviting, (open) => {
  if (open) inviteForm.value = { name: '', email: '', role: 'staff' };
});
</script>

<template>
  <div>
    <PageHead
      eyebrow="Team"
      title="Who's in the workspace"
      sub="Give each person exactly the access their job needs — the server enforces every permission, this page just makes it visible."
    >
      <template v-if="manage" #actions>
        <Button
          :icon="UserPlus"
          :disabled="!!(seats && activeSeats >= seats)"
          :title="seats && activeSeats >= seats ? 'Seat limit reached — upgrade in Settings' : undefined"
          @click="inviting = true"
        >
          Invite
        </Button>
      </template>
    </PageHead>

    <p v-if="seats" class="text-[12.5px] text-sub mb-4">
      <span class="num font-medium text-ink">{{ activeSeats }}</span> of {{ seats }} seats used on the
      {{ workspace?.plan_info?.label }} plan.
      <template v-if="activeSeats >= seats"> Upgrade in Settings → Plan to add more.</template>
    </p>

    <Loading v-if="!members" />

    <Empty v-else-if="members.length === 0" :icon="Users" title="Just you so far" />

    <div v-else class="card overflow-hidden">
      <div
        v-for="m in members"
        :key="m.id"
        :class="[
          'flex flex-wrap items-center gap-3 px-4 py-3.5 border-b hairline last:border-0',
          m.status === 'disabled' ? 'opacity-55' : '',
        ]"
      >
        <div
          class="w-9 h-9 rounded-full bg-teal-tint text-teal-deep grid place-items-center font-display font-semibold text-[13px] shrink-0"
        >
          {{ initials(m) }}
        </div>

        <div class="min-w-0 flex-1">
          <p class="text-[13.5px] font-medium">
            {{ m.name }} <span v-if="isSelf(m)" class="text-sub font-normal">(you)</span>
          </p>
          <p class="text-[12px] text-sub truncate">
            {{ m.email
            }}{{
              m.last_login_at ? ` · last seen ${ago(m.last_login_at)}` : m.status === 'invited' ? ' · invite pending' : ''
            }}
          </p>
        </div>

        <div class="flex items-center gap-2 ml-auto">
          <Chip v-if="m.status === 'invited'" tone="warn">Invited</Chip>
          <Chip v-if="m.status === 'disabled'">Disabled</Chip>

          <Select
            v-if="manage && m.role !== 'owner' && !isSelf(m)"
            class="!w-auto text-[12.5px] !py-1.5"
            :model-value="m.role"
            :options="roleOptions"
            :disabled="busy"
            :aria-label="`Role for ${m.name}`"
            @update:model-value="(v) => act(() => api.patch(`/workspace/team/${m.id}`, { role: v }), 'Role updated')"
          />
          <Chip v-else :tone="ROLE_TONE[m.role]" class="capitalize">{{ ROLES[m.role]?.label || m.role }}</Chip>

          <template v-if="manage && m.role !== 'owner' && !isSelf(m)">
            <Button
              kind="bare"
              size="sm"
              :busy="busy"
              :icon="m.status === 'disabled' ? ShieldCheck : ShieldOff"
              :title="m.status === 'disabled' ? 'Re-enable access' : 'Disable access (keeps history)'"
              @click="
                act(
                  () =>
                    api.patch(`/workspace/team/${m.id}`, {
                      status: m.status === 'disabled' ? 'active' : 'disabled',
                    }),
                  m.status === 'disabled' ? 'Access re-enabled' : 'Access disabled',
                )
              "
            />
            <Button
              kind="bare"
              size="sm"
              :icon="Trash2"
              title="Remove from workspace"
              :busy="busy"
              @click="
                () => {
                  if (window.confirm(`Remove ${m.name} from the workspace? This can't be undone.`)) {
                    act(() => api.del(`/workspace/team/${m.id}`), 'Member removed');
                  }
                }
              "
            />
          </template>
        </div>
      </div>
    </div>

    <!-- role legend -->
    <div class="mt-6 grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
      <div v-for="(r, k) in ROLES" :key="k" class="rounded-lg border hairline p-3.5">
        <Chip :tone="ROLE_TONE[k]" class="capitalize">{{ r.label }}</Chip>
        <p class="text-[12px] text-sub mt-1.5">{{ r.blurb }}</p>
      </div>
    </div>

    <!-- invite modal -->
    <Modal :open="inviting" title="Invite a teammate" @close="inviting = false">
      <div class="space-y-4">
        <Field label="Name">
          <input v-model="inviteForm.name" class="field" autofocus />
        </Field>
        <Field label="Email">
          <input v-model="inviteForm.email" type="email" class="field" />
        </Field>
        <Field label="Role">
          <div class="space-y-2">
            <label
              v-for="r in ASSIGNABLE"
              :key="r"
              :class="[
                'flex items-start gap-2.5 rounded-lg border p-3 cursor-pointer transition',
                inviteForm.role === r ? 'border-teal bg-teal-tint/50' : 'hairline hover:border-teal/40',
                r === 'admin' && !canGrantAdmin ? 'opacity-45 pointer-events-none' : '',
              ]"
            >
              <input
                type="radio"
                name="role"
                class="mt-0.5 accent-[rgb(var(--teal))]"
                :checked="inviteForm.role === r"
                :disabled="r === 'admin' && !canGrantAdmin"
                @change="inviteForm.role = r"
              />
              <span>
                <span class="text-[13.5px] font-medium block">
                  {{ ROLES[r].label
                  }}<span v-if="r === 'admin' && !canGrantAdmin" class="text-sub font-normal">
                    — only the owner can grant this
                  </span>
                </span>
                <span class="text-[12px] text-sub">{{ ROLES[r].blurb }}</span>
              </span>
            </label>
          </div>
        </Field>
      </div>
      <div class="flex justify-end gap-2 mt-5">
        <Button kind="ghost" @click="inviting = false">Cancel</Button>
        <Button :busy="busy" :icon="UserPlus" :disabled="!inviteForm.name || !inviteForm.email" @click="invite">
          Send invite
        </Button>
      </div>
    </Modal>

    <!-- invite link -->
    <Modal :open="!!inviteLink" title="Invite created" @close="inviteLink = null">
      <p class="text-[13px] text-sub mb-3">
        Share this link with them — they'll set a password and land straight in the workspace.
      </p>
      <div class="flex items-center gap-2">
        <input class="field num text-[12px]" readonly :value="inviteLink || ''" @focus="(e) => e.target.select()" />
        <Button kind="soft" size="sm" :icon="Copy" @click="copyLink">Copy</Button>
      </div>
      <p class="text-[11.5px] text-sub mt-3">
        In production this would also go out by email — the demo build keeps it as a link.
      </p>
    </Modal>
  </div>
</template>
