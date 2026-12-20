<template>
  <Transition name="dock" @enter="reveal">
    <section v-if="part" ref="card" class="dock" :aria-label="label">
      <Transition name="ot-swap" mode="out-in" @enter="reveal">
        <div :key="part"><slot /></div>
      </Transition>
    </section>
  </Transition>
</template>

<script setup>
import { nextTick, ref } from 'vue'
import { lessMotion } from '@/lib/motion/lessMotion'
import { pageScroller } from '@/lib/pageScroller'

/**
 * The card at the foot of a list or a drawing: what was chosen on it, and
 * what may be done to that. It stays in sight while the rest goes on under
 * it, and the one thing it speaks of is never left behind it.
 */
/** Kept between the card and what it speaks of. */
const AIR = 24

const props = defineProps({
  /** Which of its contents it holds, as a key; '' shuts it. */
  part: { type: String, required: true },
  label: { type: String, required: true },
  /** What it speaks of, as a selector among what it stands under; none when that is not one thing. */
  about: { type: String, default: '' },
})

const card = ref(null)
async function reveal() {
  await nextTick()
  const under = card.value?.parentElement
  const one = props.about && under?.querySelector(props.about)
  if (!one) return
  const page = pageScroller(under)
  const sight = page.getBoundingClientRect()
  const { top, bottom } = one.getBoundingClientRect()
  const behind = bottom - (sight.bottom - card.value.offsetHeight - AIR * 2)
  const above = sight.top + AIR - top
  const by = above > 0 ? -above : Math.max(0, behind)
  if (by) page.scrollBy({ top: by, behavior: lessMotion() ? 'auto' : 'smooth' })
}
defineExpose({ reveal })
</script>

<style scoped>
.dock {
  position: sticky;
  inset-block-end: calc(var(--ot-s-3) - var(--page-pad, 0px));
  z-index: 3;
  overflow-y: auto;
  inline-size: 100%;
  max-inline-size: 60rem;
  /* Never taller than the page under the top bar: a long form is scrolled within it. */
  max-block-size: calc(100dvh - var(--ot-s-20) - var(--ot-s-3));
  margin-inline: auto;
  padding: var(--ot-s-4);
  border: 1px solid var(--ot-border-strong);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-lg);
}

.dock-enter-active,
.dock-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-drawer);
}

.dock-leave-active {
  transition-duration: var(--ot-d-fast), var(--ot-d-base);
}

.dock-enter-from,
.dock-leave-to {
  opacity: 0;
  transform: translateY(var(--ot-s-10));
}

@container register (max-width: 560px) {
  .dock {
    padding: var(--ot-s-3);
  }
}
</style>
