<template>
  <li ref="line" class="ot-line" :class="{ 'is-open': open }">
    <div class="ot-line__head">
      <slot name="before" />
      <component
        :is="fixed ? 'div' : 'button'"
        class="ot-line__name"
        :type="fixed ? undefined : 'button'"
        :aria-expanded="fixed ? undefined : open ? 'true' : 'false'"
        @click="!fixed && emit('toggle')"
      >
        <slot />
        <i v-if="!fixed" class="bi bi-chevron-down ot-line__turn" aria-hidden="true"></i>
      </component>
      <slot name="after" />
    </div>

    <Transition appear name="ot-fold" @after-enter="shown">
      <div v-if="open" class="ot-fold">
        <div class="ot-line__more"><slot name="more" /></div>
      </div>
    </Transition>
  </li>
</template>

<script setup>
import { ref } from 'vue'
import { intoSight } from '@/lib/motion/intoSight'

/**
 * One line of a list (assets/ui/lines.css): what it is called, the boxes
 * changed most before or after it, and the rest of it, which opens under it.
 */
const props = defineProps({
  open: { type: Boolean, default: false },
  /** It opens on nothing: it is only read. */
  fixed: { type: Boolean, default: false },
  /** The field of a new one that is written first: it takes the focus once the line is open. */
  begin: { type: String, default: '' },
})
const emit = defineEmits(['toggle'])

const line = ref(null)

/** Opened near the foot of a panel, the rest of it is brought into sight. */
function shown() {
  intoSight(line.value)
  if (props.begin) line.value?.querySelector(props.begin)?.focus({ preventScroll: true })
}
</script>
