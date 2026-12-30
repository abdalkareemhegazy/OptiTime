<template>
  <ActForm v-slot="{ wrong }" act="attach" :problems="problems" :send="send" :units="units">
    <AppSelectField v-model="kind" :label="t(`${KEY}.kind`)">
      <option v-for="one in FILE_KINDS" :key="one" :value="one">
        {{ t(`pages.equipment.documents.kinds.${one}`) }}
      </option>
    </AppSelectField>
    <AppFileField
      v-model="file"
      :accept="FILE_TYPES.map((type) => `.${type}`).join()"
      :error="file ? problems.file : wrong.file"
      :hint="t(`${KEY}.hint`)"
      :label="t(`${KEY}.file`)"
    />
    <p v-if="units.length > 1" class="ot-form__hint">{{ t(`${KEY}.once`) }}</p>
  </ActForm>
</template>

<script setup>
import { computed, ref, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFileField from '@/components/common/AppFileField.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { FILE_KINDS, FILE_TYPES } from '@/features/equipment/lib/equipment'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import ActForm from '@/features/equipment/ui/components/acts/ActForm.vue'

/**
 * A document given to units: what it is, and its file, sent once however
 * many they are. One of a kind they have none of yet is most likely next.
 */
const PAGE = 'pages.equipment'
const KEY = `${PAGE}.acts.attach`

const props = defineProps({
  units: { type: Array, required: true },
  /** The kinds of those they have already. */
  had: { type: Array, default: () => [] },
})
const { t } = useI18n()
const { store } = useEquipment()

const kind = ref(FILE_KINDS.find((one) => !props.had.includes(one)) ?? 'other')
const file = shallowRef(null)

const problems = computed(() => {
  if (!file.value) return { file: t(`${KEY}.needed`) }
  const type = file.value.name.split('.').at(-1).toLowerCase()
  return FILE_TYPES.includes(type) ? {} : { file: t(`${PAGE}.errors.fileType`) }
})
const send = (ids) => store.attach(ids, { file: file.value, kind: kind.value })
</script>
