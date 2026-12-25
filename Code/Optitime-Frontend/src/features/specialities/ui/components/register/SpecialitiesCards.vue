<template>
  <section v-for="group in groups" :key="group.key">
    <h3 class="ot-cards__head" :style="{ '--tint': group.tint }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ t(`${KEY}.groups.${group.key}`) }}</span>
      <span class="ot-reg__tally">{{ counted(`${KEY}.shown`, group.size) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(view, index) in group.rows" :key="view.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openId === view.id }"
          :data-row="view.id"
          @click="emit('open', view.id)"
        >
          <span class="ot-card__top">
            <span class="ot-card__name">{{ view.name }}</span>
            <span class="ot-code" dir="ltr">{{ view.code }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ teachers(view) }}</span>
            <span v-if="view.teachers">{{ place(view) }}</span>
            <span>{{ sections(view) }}</span>
          </span>
          <span class="ot-card__badges">
            <SpecialityBadge :state="view.state" />
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { useSpecialityWords } from '@/features/specialities/model/composables/useSpecialityWords'
import SpecialityBadge from '@/features/specialities/ui/components/register/SpecialityBadge.vue'

/** The specialities on a phone: a short card each, the table's values in a sentence. */
const KEY = 'pages.specialities'

defineProps({
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t, counted, teachers, place, sections } = useSpecialityWords()
</script>
