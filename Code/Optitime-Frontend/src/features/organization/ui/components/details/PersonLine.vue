<template>
  <component
    :is="press ? 'button' : 'div'"
    :type="press ? 'button' : undefined"
    class="ot-row"
    :class="{ 'is-link': press }"
    :disabled="press && disabled"
  >
    <span class="ot-row__mark" aria-hidden="true">{{ initialsOf(name) }}</span>
    <span class="ot-row__body">
      <span class="ot-row__title">{{ name }}</span>
      <span v-if="where" class="ot-row__meta">{{ where }}</span>
    </span>
    <span v-if="$slots.default" class="ot-row__end"><slot /></span>
  </component>
</template>

<script setup>
import { computed } from 'vue'
import { initialsOf, localName, text } from '@/lib/names'

/**
 * A member of staff in a line: their name, and their role and where they
 * work. Pressed whole where pressing chooses them; what may be done to them
 * stands at its end.
 */
const props = defineProps({
  /** As the API sends staff: `name`, `name_en`, `email`, `role`, `department`, `unit`. */
  person: { type: Object, required: true },
  press: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  /** Said instead of their role and place. */
  meta: { type: String, default: '' },
})

const name = computed(() => localName(props.person) || text(props.person.email))
const where = computed(
  () =>
    props.meta ||
    [localName(props.person.role), localName(props.person.unit || props.person.department)]
      .filter(Boolean)
      .join(' · '),
)
</script>
