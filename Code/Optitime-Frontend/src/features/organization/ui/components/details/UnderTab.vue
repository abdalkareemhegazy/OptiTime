<template>
  <div class="ot-about">
    <AppButton
      v-if="canAdd"
      class="ot-facts__press"
      icon="bi bi-plus-lg"
      size="small"
      variant="ghost"
      @click="desk.editor.openCreate(child, preset)"
    >
      {{ t(`${PAGE}.new.${child}`) }}
    </AppButton>

    <AppEmpty
      v-if="!rows.length"
      :icon="KIND_ICONS[child]"
      :text="t(`${KEY}.noneText.${view.kind}`)"
      :title="t(`${KEY}.none.${view.kind}`)"
    />
    <div v-else class="ot-list">
      <button
        v-for="row in rows"
        :key="row.id"
        type="button"
        class="ot-row is-link"
        @click="shown.open = keyOf(row)"
      >
        <span
          class="ot-row__mark"
          :style="{ '--ot-mark': row.tint || undefined }"
          aria-hidden="true"
        >
          <i :class="KIND_ICONS[child]"></i>
        </span>
        <span class="ot-row__body">
          <span class="ot-row__title">{{ row.name }}</span>
          <span class="ot-row__meta">
            <span dir="ltr">{{ row.code }}</span> · {{ line(row) }}
          </span>
        </span>
        <span class="ot-row__end">
          <StructureBadge :view="row" />
          <i class="bi bi-chevron-left ot-row__go" aria-hidden="true"></i>
        </span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import { childrenOf, keyOf } from '@/features/organization/lib/structureRegister'
import { KIND_ICONS } from '@/features/organization/lib/structureView'
import { useLeaderWords } from '@/features/organization/model/composables/useLeaderWords'
import { useStructureDesk } from '@/features/organization/model/composables/useStructureActions'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import StructureBadge from '@/features/organization/ui/components/register/StructureBadge.vue'

/**
 * What is directly under a faculty or an office: its departments, or the
 * offices under it, each with who leads it; one pressed opens in its place,
 * and another is added under it from here.
 */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.details.under`

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const { can, shown, views } = useStructure()
const desk = useStructureDesk()
const { line } = useLeaderWords()

const child = computed(() => (props.view.kind === 'faculty' ? 'department' : 'unit'))
const rows = computed(() => childrenOf(views.value, props.view))
const preset = computed(() =>
  props.view.kind === 'faculty' ? { faculty_id: props.view.id } : { parent_id: props.view.id },
)
/** A closed one takes nothing new under it. */
const canAdd = computed(() => props.view.isOpen && can[child.value].create.value)
</script>
