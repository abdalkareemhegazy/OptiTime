<template>
  <RegisterWait v-if="!store.initialized" :rows="6" />

  <AppEmpty
    v-else-if="store.loadError && !units.length"
    error
    icon="bi bi-wifi-off"
    :text="t(`${KEY}.errorText`)"
    :title="t(`${KEY}.errorTitle`)"
  >
    <AppButton icon="bi bi-arrow-clockwise" :loading="store.loading" @click="store.refresh()">
      {{ t(`${KEY}.retry`) }}
    </AppButton>
  </AppEmpty>

  <EquipmentPlan v-else-if="shown.side === 'plan'" />

  <AppEmpty
    v-else-if="!groups.length"
    :icon="narrowed ? 'bi bi-search' : 'bi bi-pc-display'"
    :text="t(`${KEY}.${narrowed ? 'searchText' : 'noneText'}`)"
    :title="t(`${KEY}.${narrowed ? 'searchTitle' : 'none'}`)"
  >
    <AppButton v-if="narrowed" icon="bi bi-x-lg" @click="clear()">
      {{ t('common.register.clearAll') }}
    </AppButton>
  </AppEmpty>

  <template v-else>
    <component
      :is="(phone ? CARDS : TABLES)[shown.side]"
      v-bind="adding"
      :groups="pageGroups"
      :open-key="shown.open"
      @open="toggle"
    />
    <AppPagination
      class="ot-register__pages"
      :from="from"
      :page="page"
      :page-size="pageSize"
      :to="to"
      :total="total"
      @update:page="turn"
      @update:page-size="setPageSize"
    />
    <PickedUnits v-if="shown.side === 'units'" />
  </template>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import PickedUnits from '@/features/equipment/ui/components/acts/PickedUnits.vue'
import EquipmentPlan from '@/features/equipment/ui/components/plan/EquipmentPlan.vue'
import KindsCards from '@/features/equipment/ui/components/register/KindsCards.vue'
import KindsTable from '@/features/equipment/ui/components/register/KindsTable.vue'
import UnitsCards from '@/features/equipment/ui/components/register/UnitsCards.vue'
import UnitsTable from '@/features/equipment/ui/components/register/UnitsTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/**
 * The side shown: the kinds or the units a page at a time, under their
 * headings, a table on a desk and short cards on a phone; or the places they
 * are kept in, drawn.
 */
const KEY = 'pages.equipment.empty'
const TABLES = { kinds: KindsTable, units: UnitsTable }
const CARDS = { kinds: KindsCards, units: UnitsCards }

const emit = defineEmits(['create'])
const { t } = useI18n()
const { store, can, units, groups, shown, asked, narrowed, clear, toggle } = useEquipment()
const phone = useMedia('(max-width: 720px)')

/** What only the kinds have: a press under each heading for another in it. */
const adding = computed(() =>
  shown.side === 'kinds'
    ? { canCreate: can.create.value, onCreate: (preset) => emit('create', preset) }
    : {},
)

const { page, pageSize, total, from, to, setPageSize, pageGroups, turn } = usePagedGroups(
  () => groups.value,
  { storageKey: 'equipment', asked, openId: () => shown.open.split(':')[1] ?? '' },
)
</script>
