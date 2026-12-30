<template>
  <section class="pgl" :class="{ 'is-compact': compact }" :aria-label="t(`${KEY}.plans.title`)">
    <header v-if="!compact" class="pgl__head">
      <h2><i class="bi bi-collection" aria-hidden="true"></i>{{ t(`${KEY}.plans.title`) }}</h2>
    </header>

    <div class="pgl__tools">
      <div class="pgl__tabs" role="tablist" :aria-label="t(`${KEY}.plans.title`)">
        <button
          v-for="tab in TABS"
          :key="tab"
          type="button"
          role="tab"
          class="pgl__tab"
          :class="{ 'is-on': shown === tab }"
          :aria-selected="shown === tab ? 'true' : 'false'"
          @click="shown = tab"
        >
          {{ t(`${KEY}.plans.tabs.${tab}`) }}
          <span>{{ number(counts[tab], locale) }}</span>
        </button>
      </div>
      <label v-if="plans.length > 3" class="pgl__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          v-model="search"
          type="search"
          :aria-label="t(`${KEY}.plans.search`)"
          :placeholder="t(`${KEY}.plans.search`)"
        />
      </label>
    </div>

    <div v-if="loading && !plans.length" class="pgl__grid" aria-busy="true">
      <span v-for="n in 3" :key="n" class="pgl__skel"></span>
    </div>
    <p v-else-if="!plans.length" class="pgl__empty">
      <i class="bi bi-inbox" aria-hidden="true"></i>{{ t(`${KEY}.plans.empty`) }}
    </p>
    <p v-else-if="!listed.length" class="pgl__empty">
      <i class="bi bi-funnel" aria-hidden="true"></i>{{ t(`${KEY}.plans.none`) }}
    </p>
    <ul v-else class="pgl__grid">
      <li v-for="(plan, index) in listed" :key="plan.id" :style="{ '--i': index }">
        <button
          type="button"
          class="pcard"
          :class="[`is-${plan.status}`, { 'is-open': plan.id === openId }]"
          :aria-current="plan.id === openId ? 'true' : undefined"
          @click="$emit('open', plan.id)"
        >
          <span class="pcard__top">
            <span class="pcard__status">
              <i
                :class="plan.status === 'applied' ? 'bi bi-check2-circle' : 'bi bi-pencil-square'"
                aria-hidden="true"
              ></i>
              {{ t(`${KEY}.plans.statuses.${plan.status}`) }}
            </span>
            <span class="pcard__when">{{ updatedText(plan) }}</span>
          </span>
          <span class="pcard__name">{{ plan.name || scopeText(plan) }}</span>
          <span class="pcard__facts">
            <span>
              <i
                :class="plan.scope_type === 'building' ? 'bi bi-building' : 'bi bi-door-closed'"
                aria-hidden="true"
              ></i>
              {{ scopeText(plan) }}
            </span>
            <span
              ><i class="bi bi-calendar-range" aria-hidden="true"></i>{{ rangeText(plan) }}</span
            >
            <span>
              <i :class="plan.from_time ? 'bi bi-clock' : 'bi bi-sun'" aria-hidden="true"></i>
              <bdi v-if="plan.from_time" dir="ltr">{{ plan.from_time }}–{{ plan.to_time }}</bdi>
              <template v-else>{{ t(`${KEY}.scope.allDay`) }}</template>
            </span>
          </span>
          <span v-if="plan.summary?.counts" class="pcard__done">
            <span class="is-moved"
              ><i class="bi bi-arrow-left-right" aria-hidden="true"></i
              >{{
                t(`${KEY}.plans.moved`, {
                  n: number(
                    (plan.summary.counts.room || 0) + (plan.summary.counts.move || 0),
                    locale,
                  ),
                })
              }}</span
            >
            <span class="is-off"
              ><i class="bi bi-x-octagon" aria-hidden="true"></i
              >{{
                t(`${KEY}.plans.off`, { n: number(plan.summary.counts.call_off || 0, locale) })
              }}</span
            >
          </span>
          <span v-else class="pcard__go">
            {{ t(`${KEY}.plans.continue`) }}
            <i :class="rtl ? 'bi bi-arrow-left' : 'bi bi-arrow-right'" aria-hidden="true"></i>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
/**
 * The closure plans kept: drafts to finish and plans applied, by tab and
 * search; each card says what it closes, on which days and hours, and what
 * it did. As a grid on the start screen, one column in the drawer.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY, number } from '@/features/emergency/lib/emergency'
import { dateFormat, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const props = defineProps({
  plans: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  openId: { type: String, default: '' },
  compact: { type: Boolean, default: false },
})

defineEmits(['open'])
const { t, locale } = useI18n()
const rtl = computed(() => locale.value === 'ar')

const TABS = ['all', 'draft', 'applied']
const shown = ref('all')
const search = ref('')

const counts = computed(() => ({
  all: props.plans.length,
  draft: props.plans.filter((plan) => plan.status === 'draft').length,
  applied: props.plans.filter((plan) => plan.status === 'applied').length,
}))

const listed = computed(() => {
  const term = search.value.trim().toLowerCase()
  return props.plans.filter((plan) => {
    if (shown.value !== 'all' && plan.status !== shown.value) return false
    if (!term) return true
    return [plan.name, plan.building?.code, ...(plan.rooms ?? []).map((room) => room.code)].some(
      (value) => `${value || ''}`.toLowerCase().includes(term),
    )
  })
})

function scopeText(plan) {
  if (plan.scope_type === 'building') {
    return plan.building ? `${plan.building.code} — ${localName(plan.building)}` : ''
  }
  const codes = (plan.rooms ?? []).map((room) => room.code)
  const glue = locale.value === 'ar' ? '، ' : ', '
  return codes.length > 3
    ? t(`${KEY}.plans.rooms`, {
        list: codes.slice(0, 3).join(glue),
        more: number(codes.length - 3, locale.value),
      })
    : codes.join(glue)
}

function rangeText(plan) {
  const from = sayDate(plan.from, locale.value, { weekday: false })
  return plan.to && plan.to !== plan.from
    ? `${from} – ${sayDate(plan.to, locale.value, { weekday: false })}`
    : from
}

function updatedText(plan) {
  const at = plan.applied_at || plan.created_at
  if (!at) return ''
  return dateFormat(locale.value, {
    day: 'numeric',
    month: 'short',
  }).format(new Date(at))
}
</script>

<style scoped>
.pgl {
  display: grid;
  gap: 12px;
}

.pgl__head h2 {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.pgl__head h2 i {
  color: #e11d48;
}

.pgl__tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.pgl__tabs {
  display: inline-flex;
  gap: 4px;
  padding: 4px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.pgl__tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.pgl__tab span {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #64748b 14%, transparent);
  font-size: var(--ot-t-xs);
}

.pgl__tab.is-on {
  background: var(--ot-surface);
  color: #be123c;
  box-shadow: var(--ot-shadow-sm);
}

.pgl__tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.pgl__search {
  position: relative;
  flex: 1 1 200px;
  max-width: 320px;
  display: flex;
  align-items: center;
}

.pgl__search i {
  position: absolute;
  inset-inline-start: 12px;
  font-size: 13px;
  color: var(--ot-text-muted);
}

.pgl__search input {
  width: 100%;
  height: 38px;
  box-sizing: border-box;
  padding-inline: 34px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.pgl__search input:focus {
  outline: none;
  border-color: #e11d48;
  box-shadow: 0 0 0 3px color-mix(in srgb, #e11d48 15%, transparent);
}

.pgl__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.pgl.is-compact .pgl__grid {
  grid-template-columns: minmax(0, 1fr);
}

.pgl.is-compact .pgl__search {
  max-width: none;
}

.pgl__skel {
  height: 132px;
  border-radius: var(--ot-r-lg);
  background: linear-gradient(90deg, var(--ot-surface-3), var(--ot-surface-2), var(--ot-surface-3));
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
}

.pgl__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 16px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.pcard {
  --tone: #d97706;
  display: grid;
  gap: 8px;
  width: 100%;
  height: 100%;
  padding: 14px 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background:
    linear-gradient(var(--ot-surface), var(--ot-surface)) padding-box,
    linear-gradient(
        135deg,
        color-mix(in srgb, var(--tone) 40%, transparent),
        var(--ot-border-soft) 45%
      )
      border-box;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  animation: ot-settle 0.32s var(--ot-ease) both;
  animation-delay: calc(min(var(--i), 9) * 35ms);
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.pcard:hover {
  transform: translateY(-2px);
  box-shadow: 0 16px 30px -24px rgba(15, 23, 42, 0.7);
}

.pcard:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.pcard.is-applied {
  --tone: #059669;
}

.pcard.is-open {
  border-color: var(--tone);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--tone) 16%, transparent);
}

.pcard__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.pcard__status {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 13%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
}

.pcard__when {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.pcard__name {
  overflow: hidden;
  font-size: var(--ot-t-base);
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pcard__facts {
  display: grid;
  gap: 4px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.pcard__facts span {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pcard__done {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  padding-top: 8px;
  border-top: 1px dashed var(--ot-border-soft);
}

.pcard__done span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.pcard__done .is-moved {
  background: color-mix(in srgb, #10b981 12%, transparent);
  color: #047857;
}

.pcard__done .is-off {
  background: color-mix(in srgb, #f43f5e 12%, transparent);
  color: #be123c;
}

.pcard__go {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding-top: 8px;
  border-top: 1px dashed var(--ot-border-soft);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #b45309;
}

@media (prefers-reduced-motion: reduce) {
  .pgl__skel,
  .pcard {
    animation: none;
    transition: none;
  }
}
</style>
