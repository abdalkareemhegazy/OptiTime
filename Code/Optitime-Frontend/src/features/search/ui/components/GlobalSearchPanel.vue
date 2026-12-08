<template>
  <transition name="gs">
    <div v-if="open" class="gs" role="listbox" :aria-label="t(`${KEY}.title`)">
      <!-- Still typing, or too little to go on -->
      <p v-if="tooShort" class="gs__note">
        <i class="bi bi-keyboard" aria-hidden="true"></i>
        {{ t(`${KEY}.tooShort`, { count: minLength }) }}
      </p>

      <p v-else-if="busy && !rows.length" class="gs__note">
        <span class="gs__spin" aria-hidden="true"></span>
        {{ t(`${KEY}.searching`) }}
      </p>

      <p v-else-if="failed" class="gs__note is-bad">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        {{ t(`${KEY}.failed`) }}
      </p>

      <p v-else-if="empty" class="gs__note">
        <i class="bi bi-search" aria-hidden="true"></i>
        {{ t(`${KEY}.none`, { term }) }}
      </p>

      <template v-else>
        <section v-for="group in groups" :key="group.type" class="gs__group">
          <h3 class="gs__head">
            <i :class="iconFor(group.type)" aria-hidden="true"></i>
            {{ t(`${KEY}.groups.${group.type}`) }}
            <span v-if="group.more" class="gs__more">{{ t(`${KEY}.more`) }}</span>
          </h3>

          <button
            v-for="item in group.items"
            :key="`${group.type}-${item.id}`"
            type="button"
            class="gs__row"
            :class="{ 'is-on': isHighlighted(group.type, item.id) }"
            role="option"
            :aria-selected="isHighlighted(group.type, item.id) ? 'true' : 'false'"
            @click="$emit('choose', { type: group.type, item })"
            @mousemove="$emit('point', { type: group.type, item })"
          >
            <span class="gs__body">
              <span class="gs__title">{{ item.title || '—' }}</span>
              <span v-if="item.subtitle" class="gs__sub">{{ item.subtitle }}</span>
            </span>
            <span v-if="badgeFor(group.type, item)" class="gs__badge">
              {{ badgeFor(group.type, item) }}
            </span>
            <i class="gs__go bi bi-arrow-return-left" aria-hidden="true"></i>
          </button>
        </section>

        <p class="gs__foot">
          <kbd>↑</kbd><kbd>↓</kbd>
          <span>{{ t(`${KEY}.walk`) }}</span>
          <kbd>↵</kbd>
          <span>{{ t(`${KEY}.open`) }}</span>
          <kbd>esc</kbd>
          <span>{{ t(`${KEY}.close`) }}</span>
        </p>
      </template>
    </div>
  </transition>
</template>

<script setup>
/**
 * What the search box drops down: results in groups, one row highlighted,
 * and a line at the bottom saying which keys do what.
 *
 * It holds no state of its own — the box above it owns the search — so the
 * same panel can be opened from anywhere that has a term and an answer.
 */
import { useI18n } from 'vue-i18n'
import { iconFor } from '@/features/search/lib/searchTargets'

const KEY = 'nav.search'

const props = defineProps({
  open: { type: Boolean, default: false },
  term: { type: String, default: '' },
  groups: { type: Array, default: () => [] },
  rows: { type: Array, default: () => [] },
  busy: { type: Boolean, default: false },
  failed: { type: Boolean, default: false },
  tooShort: { type: Boolean, default: false },
  empty: { type: Boolean, default: false },
  minLength: { type: Number, default: 2 },
  /** The row the keyboard is on, as `{ type, item }`. */
  highlighted: { type: Object, default: null },
})

defineEmits(['choose', 'point'])

const { t, te } = useI18n()

/**
 * A room's badge is the kind of room it is, which the server sends as the
 * value it stores ("class"). It is shown here the way the rooms screen shows
 * it, in the reader's language; anything else is shown as it came.
 */
function badgeFor(type, item) {
  const badge = `${item?.badge ?? ''}`.trim()
  if (!badge) return ''
  if (type === 'room') {
    const key = `pages.roomsManagement.types.${badge}`
    return te(key) ? t(key) : badge
  }
  return badge
}

function isHighlighted(type, id) {
  return props.highlighted?.type === type && `${props.highlighted?.item?.id}` === `${id}`
}
</script>

<style scoped>
.gs {
  position: absolute;
  inset-inline: 0;
  top: calc(100% + 8px);
  z-index: 40;
  max-block-size: min(70dvh, 30rem);
  overflow-y: auto;
  padding: 8px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg, 22px);
  background: color-mix(in srgb, var(--ot-surface) 94%, transparent);
  backdrop-filter: blur(16px);
  -webkit-backdrop-filter: blur(16px);
  box-shadow: var(--ot-shadow-xl);
  scrollbar-width: thin;
}

.gs__note {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 1.35rem 1rem;
  color: var(--ot-text-muted);
  font-size: var(--ot-t-sm);
  text-align: center;
}

.gs__note.is-bad {
  color: var(--ot-danger, #b91c1c);
}

.gs__spin {
  inline-size: 14px;
  block-size: 14px;
  border: 2px solid var(--ot-border-strong);
  border-top-color: var(--ot-brand-500);
  border-radius: 50%;
  animation: gs-spin 0.7s linear infinite;
}

@keyframes gs-spin {
  to {
    transform: rotate(360deg);
  }
}

.gs__group + .gs__group {
  margin-block-start: 6px;
  padding-block-start: 6px;
  border-block-start: 1px solid var(--ot-border-soft);
}

.gs__head {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  padding: 7px 10px 5px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.gs__more {
  margin-inline-start: auto;
  font-size: 0.62rem;
  font-weight: 700;
  letter-spacing: 0;
  text-transform: none;
  color: var(--ot-text-faint);
}

.gs__row {
  display: flex;
  align-items: center;
  gap: 10px;
  inline-size: 100%;
  padding: 8px 10px;
  border: 1px solid transparent;
  border-radius: var(--ot-r-md, 14px);
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.gs__row.is-on {
  border-color: var(--ot-brand-200, #c9cbff);
  background: var(--ot-brand-50, #eef0ff);
}

.gs__body {
  display: grid;
  gap: 1px;
  min-inline-size: 0;
  flex: 1;
}

.gs__title {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.gs__sub {
  font-size: 0.7rem;
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.gs__badge {
  flex: none;
  padding: 2px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.66rem;
  font-weight: 800;
}

.gs__go {
  flex: none;
  opacity: 0;
  color: var(--ot-brand-600);
  font-size: 0.8rem;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.gs__row.is-on .gs__go {
  opacity: 1;
}

.gs__foot {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 6px 0 0;
  padding: 8px 10px 4px;
  border-block-start: 1px solid var(--ot-border-soft);
  color: var(--ot-text-faint);
  font-size: 0.66rem;
}

.gs__foot kbd {
  padding: 1px 6px;
  border: 1px solid var(--ot-border);
  border-radius: 6px;
  background: var(--ot-surface-2);
  font-family: inherit;
  font-size: 0.62rem;
}

.gs-enter-active,
.gs-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.gs-enter-from,
.gs-leave-to {
  opacity: 0;
  transform: translateY(-6px) scale(0.985);
}

@media (prefers-reduced-motion: reduce) {
  .gs-enter-active,
  .gs-leave-active,
  .gs__row,
  .gs__go {
    transition: none;
  }

  .gs__spin {
    animation-duration: 2s;
  }
}
</style>
