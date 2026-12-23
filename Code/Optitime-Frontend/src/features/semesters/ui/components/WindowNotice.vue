<template>
  <transition name="notice">
    <p v-if="line" class="wn" :class="`wn--${tone}`" :style="{ '--tone': look.tone }" role="status">
      <span class="wn__icon" aria-hidden="true"><i :class="icon"></i></span>
      <span class="wn__text">
        <strong>{{ line.title }}</strong>
        <span>{{ line.text }}</span>
      </span>
    </p>
  </transition>
</template>

<script setup>
/**
 * One line on a page saying whether its work is open now: open until when,
 * shut until when, or shut since when. Nothing at all when the work has no
 * windows, which means it is open as it always was.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { daysUntil, sayMoment, windowLook } from '@/features/semesters/lib/windows'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

const KEY = 'pages.semestersManagement.windows.notice'

const props = defineProps({
  /** From useWorkWindow: { type, name_ar, name_en, guarded, open, current, next, last }. */
  state: { type: Object, default: null },
})

const { t, locale } = useI18n()
const counted = useCounted()

const look = computed(() => windowLook(props.state?.type))
const work = computed(() => localName(props.state, locale.value))

const tone = computed(() => {
  if (props.state?.open) return 'open'
  return props.state?.next ? 'waiting' : 'shut'
})

const icon = computed(() =>
  props.state?.open ? look.value.icon : props.state?.next ? 'bi bi-hourglass-split' : 'bi bi-lock',
)

const line = computed(() => {
  const state = props.state
  if (!state?.guarded) return null
  const term = (window) => localName(window?.semester)
  if (state.open && state.current) {
    const days = daysUntil(state.current.ends_at)
    const said = {
      until: sayMoment(state.current.ends_at, locale.value),
      term: term(state.current),
    }
    return {
      title: t(`${KEY}.openTitle`, { work: work.value }),
      text: days ? counted(`${KEY}.openUntil`, days, {}, said) : t(`${KEY}.openToday`, said),
    }
  }
  if (state.next) {
    return {
      title: t(`${KEY}.shutTitle`, { work: work.value }),
      text: t(`${KEY}.opensOn`, {
        from: sayMoment(state.next.starts_at, locale.value),
        until: sayMoment(state.next.ends_at, locale.value),
        term: term(state.next),
      }),
    }
  }
  return {
    title: t(`${KEY}.shutTitle`, { work: work.value }),
    text: state.last
      ? t(`${KEY}.closedOn`, { at: sayMoment(state.last.ends_at, locale.value) })
      : t(`${KEY}.noneOpen`),
  }
})
</script>

<style scoped>
.wn {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 0;
  padding: 12px 16px;
  border: 1px solid color-mix(in srgb, var(--tone) 28%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--tone) 7%, var(--ot-surface));
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
}

.wn--waiting {
  --tone: #d97706 !important;
}

.wn--shut {
  --tone: #e11d48 !important;
}

.wn__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 11px;
  background: var(--tone);
  color: #fff;
  font-size: 15px;
  box-shadow: 0 6px 14px color-mix(in srgb, var(--tone) 28%, transparent);
}

.wn--open .wn__icon {
  animation: breathe 3s var(--ot-ease-in-out) infinite;
}

@keyframes breathe {
  50% {
    box-shadow: 0 0 0 6px color-mix(in srgb, var(--tone) 14%, transparent);
  }
}

.wn__text {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.wn__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.wn__text span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.notice-enter-active,
.notice-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.notice-enter-from,
.notice-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

@media (prefers-reduced-motion: reduce) {
  .wn--open .wn__icon {
    animation: none;
  }
}
</style>
