<template>
  <div class="ll">
    <p v-if="!sittings.length" class="ll__none">
      <i class="bi bi-calendar2-check" aria-hidden="true"></i>
      {{ emptyText || t(`${KEY}.lecturesNone`) }}
    </p>
    <ol v-else class="ll__days">
      <li v-for="day in days" :key="day.date" class="ll__day">
        <p class="ll__date">{{ sayDate(day.date) }}</p>
        <ul class="ll__rows">
          <li
            v-for="sitting in day.items"
            :key="sitting.id"
            class="ll__row"
            :class="sitting.cover ? `is-${sitting.cover.state}` : ''"
          >
            <span class="ll__time" dir="ltr">{{ sitting.start }}–{{ sitting.end }}</span>
            <span class="ll__what">
              <span class="ll__course">
                <bdi class="ll__code">{{ sitting.course?.code }}</bdi>
                {{ localName(sitting.course) }}
              </span>
              <small class="ll__meta">
                <span
                  ><i
                    :class="sitting.component === 'lab' ? 'bi bi-pc-display' : 'bi bi-easel2'"
                    aria-hidden="true"
                  ></i
                  >{{ sitting.section || '—' }}</span
                >
                <span v-if="sitting.room"
                  ><i class="bi bi-door-open" aria-hidden="true"></i
                  >{{ sitting.room.code || localName(sitting.room) }}</span
                >
              </small>
            </span>
            <span v-if="showCover && sitting.cover" class="ll__cover">
              <i :class="COVER_ICONS[sitting.cover.state]" aria-hidden="true"></i>
              {{ coverText(sitting.cover) }}
            </span>
          </li>
        </ul>
      </li>
    </ol>
  </div>
</template>

<script setup>
/**
 * The lectures a leave falls on, by date, each with who teaches it while the
 * teacher is away: waiting for a substitute, one proposed, one confirmed.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { COVER_ICONS, KEY } from '@/features/leaves/lib/leaves'
import { sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const props = defineProps({
  sittings: { type: Array, default: () => [] },
  /** Show who teaches each lecture (an approved leave's). */
  showCover: { type: Boolean, default: false },
  emptyText: { type: String, default: '' },
})

const { t } = useI18n()

const days = computed(() => {
  const out = new Map()
  for (const sitting of props.sittings) {
    if (!out.has(sitting.date)) out.set(sitting.date, [])
    out.get(sitting.date).push(sitting)
  }
  return [...out.entries()].map(([date, items]) => ({ date, items }))
})

function coverText(cover) {
  const name = localName(cover.substitute)
  if (cover.state === 'confirmed') return t(`${KEY}.cover.confirmed`, { name })
  if (cover.state === 'proposed') return t(`${KEY}.cover.proposed`, { name })
  return t(`${KEY}.cover.needed`)
}
</script>

<style scoped>
.ll__none {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.ll__days {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ll__date {
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.ll__rows {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ll__row {
  --tone: #64748b;
  display: grid;
  grid-template-columns: 84px minmax(0, 1fr);
  align-items: center;
  gap: 4px 10px;
  padding: 8px 12px;
  border: 1px solid var(--ot-border-soft);
  border-inline-start: 3px solid var(--tone);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.ll__row.is-needed {
  --tone: #d97706;
}

.ll__row.is-proposed {
  --tone: #2563eb;
}

.ll__row.is-confirmed {
  --tone: #059669;
}

.ll__time {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  text-align: start;
}

.ll__what {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.ll__course {
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ll__code {
  margin-inline-end: 4px;
  color: color-mix(in srgb, var(--tone) 75%, #0f172a);
}

.ll__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ll__meta span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.ll__cover {
  grid-column: 1 / -1;
  justify-self: start;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
  overflow-wrap: anywhere;
}
</style>
