<script setup>
import { useSlots } from 'vue';
import { ChevronUp, ChevronDown } from 'lucide-vue-next';
import Empty from './ui/Empty.vue';
import Loading from './ui/Loading.vue';

/**
 * The shared list table. Port of DataTable.jsx.
 *
 * columns: [{ key, label, sortKey?, className? }]
 * sort:    { sort, dir } — controlled by the page; @sort emits the sortKey
 *
 * React passed a `render(row)` function per column that returned JSX. Here each
 * column renders through a scoped slot named `cell-<key>`, which keeps the cell
 * markup in the page's own template where it is readable, and falls back to the
 * raw value (or an em dash) exactly as `row[c.key] ?? '—'` did.
 */
defineProps({
  columns: { type: Array, required: true },
  rows: { type: Array, default: null },
  loading: { type: Boolean, default: false },
  sort: { type: Object, default: null },
  sortable: { type: Boolean, default: false },
  clickableRows: { type: Boolean, default: false },
});

const emit = defineEmits(['sort', 'row']);
const slots = useSlots();
</script>

<template>
  <div class="card overflow-hidden">
    <div class="overflow-x-auto scroll-slim">
      <table class="tbl min-w-full">
        <thead>
          <tr>
            <th
              v-for="c in columns"
              :key="c.key"
              :class="[c.className || '', c.sortKey && sortable ? 'cursor-pointer hover:text-ink' : '']"
              :aria-sort="
                c.sortKey && sortable && sort?.sort === c.sortKey
                  ? sort.dir === 'asc'
                    ? 'ascending'
                    : 'descending'
                  : undefined
              "
              @click="c.sortKey && sortable ? emit('sort', c.sortKey) : undefined"
            >
              <!-- Flush: the gap between the label and the caret is gap-1. -->
              <span class="inline-flex items-center gap-1"
                >{{ c.label
                }}<template v-if="c.sortKey && sortable && sort?.sort === c.sortKey">
                  <ChevronUp v-if="sort.dir === 'asc'" :size="13" />
                  <ChevronDown v-else :size="13" /> </template
              ></span>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, i) in loading ? [] : rows || []"
            :key="row.id || i"
            :class="clickableRows ? 'cursor-pointer' : ''"
            @click="clickableRows ? emit('row', row) : undefined"
          >
            <td v-for="c in columns" :key="c.key" :class="c.className || ''">
              <slot :name="`cell-${c.key}`" :row="row">{{ row[c.key] ?? '—' }}</slot>
            </td>
          </tr>
        </tbody>
      </table>

      <Loading v-if="loading" />

      <template v-if="!loading && rows?.length === 0">
        <slot name="empty">
          <Empty title="Nothing here yet" />
        </slot>
      </template>
    </div>

    <div v-if="slots.footer" class="px-4 py-3 border-t hairline">
      <slot name="footer" />
    </div>
  </div>
</template>
