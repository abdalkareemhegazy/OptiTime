<template>
  <nav
    v-if="total > 0"
    class="pag"
    :class="{ 'is-compact': compact }"
    :aria-label="t(`${KEY}.label`)"
  >
    <p class="pag__summary" role="status" aria-live="polite">
      <span class="pag__range">{{ from }}–{{ to }}</span>
      <span class="pag__of">{{ t(`${KEY}.of`, { total: formatted }) }}</span>
    </p>

    <div v-if="pages > 1" class="pag__pages">
      <button
        type="button"
        class="pag__step"
        :aria-label="t(`${KEY}.previous`)"
        :title="t(`${KEY}.previous`)"
        :disabled="busy || page <= 1"
        @click="go(page - 1)"
      >
        <i class="bi bi-chevron-left pag__chev" aria-hidden="true"></i>
      </button>

      <ol class="pag__list">
        <li v-for="(entry, index) in pageList" :key="`${entry}-${index}`">
          <span v-if="entry === 'gap'" class="pag__gap" aria-hidden="true">…</span>
          <button
            v-else
            type="button"
            class="pag__page"
            :class="{ 'is-current': entry === page }"
            :aria-current="entry === page ? 'page' : undefined"
            :aria-label="t(`${KEY}.goTo`, { page: entry })"
            :disabled="busy"
            @click="go(entry)"
          >
            {{ entry }}
          </button>
        </li>
      </ol>

      <button
        type="button"
        class="pag__step"
        :aria-label="t(`${KEY}.next`)"
        :title="t(`${KEY}.next`)"
        :disabled="busy || page >= pages"
        @click="go(page + 1)"
      >
        <i class="bi bi-chevron-right pag__chev" aria-hidden="true"></i>
      </button>
    </div>

    <label v-if="showPageSize" class="pag__size">
      <span class="pag__size-label">{{ t(`${KEY}.perPage`) }}</span>
      <span class="pag__size-control">
        <select
          :disabled="busy"
          :value="pageSize"
          :aria-label="t(`${KEY}.perPage`)"
          @change="$emit('update:pageSize', Number($event.target.value))"
        >
          <option v-for="option in pageSizeOptions" :key="option" :value="option">
            {{ option }}
          </option>
        </select>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </span>
    </label>
  </nav>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { PAGE_SIZE_OPTIONS, pageWindow } from '@/lib/usePagination'

const KEY = 'common.pagination'

const props = defineProps({
  page: { type: Number, required: true },
  pageSize: { type: Number, required: true },
  total: { type: Number, required: true },
  /** First and last row shown, 1-based. */
  from: { type: Number, default: 0 },
  to: { type: Number, default: 0 },
  pageSizeOptions: { type: Array, default: () => [...PAGE_SIZE_OPTIONS] },
  showPageSize: { type: Boolean, default: true },
  /** While a page is being fetched, the controls wait. */
  busy: { type: Boolean, default: false },
  compact: { type: Boolean, default: false },
})

const emit = defineEmits(['update:page', 'update:pageSize'])

const { t, locale } = useI18n()

const pages = computed(() => Math.max(1, Math.ceil(props.total / Math.max(1, props.pageSize))))
const pageList = computed(() => pageWindow(props.page, pages.value, props.compact ? 0 : 1))
const formatted = computed(() =>
  new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(props.total),
)

function go(page) {
  const next = Math.min(Math.max(1, page), pages.value)
  if (next !== props.page) emit('update:page', next)
}
</script>

<style scoped>
.pag {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 16px;
  padding: 12px 18px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.pag__summary {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.pag__range {
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.pag__of {
  font-weight: 600;
}

/* ---- Page buttons ------------------------------------------------------------ */

.pag__pages {
  display: flex;
  align-items: center;
  gap: 4px;
}

.pag__list {
  display: flex;
  align-items: center;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pag__page,
.pag__step {
  display: grid;
  place-items: center;
  min-width: 34px;
  height: 34px;
  padding: 0 8px;
  border: 1px solid transparent;
  border-radius: 10px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.pag__page:hover:not(:disabled):not(.is-current),
.pag__step:hover:not(:disabled) {
  background: var(--ot-surface);
  border-color: var(--ot-border-strong);
  color: var(--ot-text);
  transform: translateY(-1px);
}

.pag__page.is-current {
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-brand-700));
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
  cursor: default;
}

.pag__page:disabled,
.pag__step:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.pag__page:focus-visible,
.pag__step:focus-visible,
.pag__size select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* The arrows point the way the language reads. */
html[dir='rtl'] .pag__chev {
  transform: scaleX(-1);
}

.pag__gap {
  display: grid;
  place-items: center;
  min-width: 22px;
  height: 34px;
  color: var(--ot-text-faint);
  font-weight: 800;
}

/* ---- Page size ------------------------------------------------------------------ */

.pag__size {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.pag__size-control {
  position: relative;
  display: inline-flex;
  align-items: center;
}

.pag__size select {
  height: 34px;
  padding-inline: 12px 28px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.pag__size-control i {
  position: absolute;
  inset-inline-end: 10px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.pag.is-compact .pag__size-label {
  display: none;
}

@media (max-width: 640px) {
  .pag {
    justify-content: center;
    padding: 12px 14px;
  }

  .pag__size-label {
    display: none;
  }

  .pag__summary {
    width: 100%;
    justify-content: center;
  }
}
</style>
