<template>
  <!-- Rarely done, under what it is. -->
  <div v-if="may.update || may.delete || like" class="ot-about__more">
    <AppButton v-if="like" icon="bi bi-copy" variant="quiet" @click="desk.editor.openLike(view)">
      {{ t(`${KEY}.like`) }}
    </AppButton>
    <AppButton
      v-if="may.update"
      :icon="view.isOpen ? 'bi bi-slash-circle' : 'bi bi-arrow-counterclockwise'"
      :loading="desk.busy.value === keyOf(view)"
      variant="quiet"
      @click="desk.setOpen(view, !view.isOpen)"
    >
      {{ t(`${KEY}.${view.isOpen ? 'close' : 'reopen'}.${view.kind}`) }}
    </AppButton>
    <AppButton v-if="may.delete" icon="bi bi-trash3" variant="danger" @click="desk.askDelete(view)">
      {{ t(`${KEY}.delete`) }}
    </AppButton>
    <p v-if="may.update && view.isOpen" class="ot-about__hint">
      {{ t(`${KEY}.closeHint.${view.kind}`) }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { usePlacesDesk } from '@/features/rooms/model/composables/usePlaceActions'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'

/**
 * What is rarely done to one, under what it is: a new room like this one,
 * taking it out of use and back, which is what stands instead of deleting
 * it, and deleting it.
 */
const KEY = 'pages.roomsManagement.details'

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const { can } = usePlaces()
const desk = usePlacesDesk()

const may = computed(() => ({
  update: can[props.view.kind].update.value,
  delete: can[props.view.kind].delete.value,
}))
const like = computed(() => props.view.kind === 'room' && can.room.create.value)
</script>
