<template>
  <div class="ot-entry">
    <div class="file">
      <span class="ot-row__mark file__mark" aria-hidden="true">
        <img v-if="picture" :src="picture" alt="" @error="unseen = picture" />
        <i v-else :class="FILE_ICONS[file.kind]"></i>
      </span>
      <span class="ot-entry__words">
        <b>{{ t(`${KEY}.kinds.${file.kind}`) }}</b>
        <span class="file__name"
          ><bdi>{{ file.name }}</bdi></span
        >
        <small>{{
          factLine([formatBytes(file.size_bytes, locale), longDate(file.added_at)])
        }}</small>
        <small v-if="file.by">{{
          t('pages.equipment.story.by', { name: localName(file.by) })
        }}</small>
        <small v-if="file.units > 1">{{ counted(`${KEY}.shared`, file.units) }}</small>
      </span>
    </div>
    <span class="file__presses">
      <AppButton
        :aria-label="`${t(`${KEY}.open`)}: ${file.name}`"
        :loading="opening"
        size="small"
        @click="open"
      >
        {{ t(`${KEY}.open`) }}
      </AppButton>
      <AppButton
        v-if="can.update.value"
        :aria-label="`${t(`${KEY}.remove`)}: ${file.name}`"
        size="small"
        variant="quiet"
        @click="emit('remove')"
      >
        {{ t(`${KEY}.remove`) }}
      </AppButton>
    </span>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import { equipmentService } from '@/features/equipment/api/equipment.service'
import { FILE_ICONS } from '@/features/equipment/lib/equipment'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { formatBytes } from '@/lib/formatBytes'
import { factLine, longDate } from '@/lib/formats'
import { localName } from '@/lib/names'

/** A document: a picture as it looks, what it is, its file and who added it; opened where the browser keeps what it reads. */
const KEY = 'pages.equipment.documents'

const props = defineProps({ file: { type: Object, required: true } })
const emit = defineEmits(['remove'])

const { t, locale, counted } = useEquipmentWords()
const { can } = useEquipment()
const toast = useToast()

/** A picture's address lasts a few minutes: one kept from before is shown by its sign until it is read anew. */
const unseen = ref('')
const picture = computed(() => (props.file.picture === unseen.value ? '' : props.file.picture))

const opening = ref(false)
async function open() {
  if (opening.value) return
  opening.value = true
  try {
    window.open(await equipmentService.fileLink(props.file.id), '_blank', 'noopener')
  } catch {
    toast.error(t(`${KEY}.openFailed`))
  } finally {
    opening.value = false
  }
}
</script>

<style scoped>
/* Its sign or its picture, then its words; the presses go under them where there is no room beside. */
.file {
  flex: 1 1 15rem;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: var(--ot-s-3);
  min-inline-size: 0;
}

.file__mark {
  inline-size: var(--ot-s-12);
  block-size: var(--ot-s-12);
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-lg);
  font-weight: 400;
}

.file__mark img {
  inline-size: 100%;
  block-size: 100%;
  object-fit: cover;
}

.file__name {
  overflow-wrap: anywhere;
}

.file__presses {
  display: flex;
  gap: var(--ot-s-1);
}
</style>
