<template>
  <AppSidePanel
    :close-label="t('common.actions.close')"
    :eyebrow="t(`${KEY}.eyebrow`)"
    icon="bi bi-stars"
    :open="open"
    :title="t(`${KEY}.title`)"
    @close="emit('update:open', false)"
  >
    <template #chips>
      <span class="re__chip">{{ counted(`${KEY}.count`, features.length, { zero: true }) }}</span>
      <span v-if="offCount" class="re__chip">{{ counted(`${KEY}.offCount`, offCount) }}</span>
    </template>

    <div class="ot-about">
      <p class="ot-about__hint">{{ t(`${KEY}.hint`) }}</p>

      <TransitionGroup
        v-if="features.length || catalogue.isNew"
        class="ot-lines"
        name="ot-list"
        tag="ol"
      >
        <FeatureLine
          v-for="feature in features"
          :key="feature.id"
          :catalogue="catalogue"
          :feature="feature"
          :open="catalogue.editing === feature.id"
          @toggle="catalogue.toggle(feature)"
        />
        <FeatureLine
          v-if="catalogue.isNew"
          key="new"
          :catalogue="catalogue"
          :feature="catalogue.draft"
          is-new
          open
          @toggle="catalogue.cancel()"
        />
      </TransitionGroup>
      <p v-else class="ot-note">
        <i class="bi bi-stars" aria-hidden="true"></i>{{ t(`${KEY}.none`) }}
      </p>

      <AppButton
        v-if="catalogue.may.create && !catalogue.isNew"
        class="catalogue__add"
        icon="bi bi-plus-lg"
        variant="quiet"
        @click="catalogue.startNew()"
      >
        {{ t(`${KEY}.new`) }}
      </AppButton>
    </div>
  </AppSidePanel>

  <AppAskDialog
    :advice="switchable ? t(`${ASK}.advice`) : ''"
    :blocked="blocked"
    :busy="catalogue.removing || Boolean(catalogue.switching)"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :code="kept?.key"
    :confirm-label="t(`${ASK}.confirm`)"
    :error="catalogue.refusal"
    :facts="facts"
    :icon="blocked ? 'bi bi-stars' : 'bi bi-trash3'"
    :name="kept ? localName(kept, locale) : ''"
    :open="Boolean(catalogue.asked)"
    :text="t(`${ASK}.${blocked ? 'blockedText' : 'text'}`)"
    :title="t(`${ASK}.${blocked ? 'blockedTitle' : 'title'}`)"
    @cancel="catalogue.cancelAsk()"
    @confirm="catalogue.remove()"
  >
    <template v-if="switchable" #instead>
      <AppButton
        icon="bi bi-toggle-off"
        :loading="Boolean(catalogue.switching)"
        variant="primary"
        @click="catalogue.switchOffInstead()"
      >
        {{ t(`${ASK}.instead`) }}
      </AppButton>
    </template>
  </AppAskDialog>
</template>

<script setup>
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { useFeatureCatalogue } from '@/features/rooms/model/composables/useFeatureCatalogue'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import FeatureLine from '@/features/rooms/ui/components/catalogue/FeatureLine.vue'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'
import { useKept } from '@/lib/useKept'

/**
 * The features a room may offer, from the head of the rooms page: each on
 * its line, written there and offered or not with its switch, a new one
 * added at the foot. One that rooms hold is not deleted; it may be switched
 * off instead, which keeps it on them and takes it out of the choices.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.catalogue`
const ASK = `${KEY}.ask`

const props = defineProps({ open: { type: Boolean, default: false } })
const emit = defineEmits(['update:open'])

const { t, locale } = useI18n()
const counted = useCounted()
const places = usePlaces()
const { features } = places
const catalogue = useFeatureCatalogue(places)

const offCount = computed(() => features.value.filter((feature) => !feature.is_active).length)

// Closed, whatever was being written on a line is let go.
watch(
  () => props.open,
  (open) => open || catalogue.cancel(),
)

/* ---- Before one goes ---------------------------------------------------------------------- */

const kept = useKept(() => catalogue.asked)
const blocked = computed(() => Boolean(kept.value?.rooms_count || catalogue.refused))
const switchable = computed(
  () => blocked.value && Boolean(kept.value?.is_active) && catalogue.may.update,
)
const facts = computed(() =>
  kept.value
    ? [
        {
          icon: 'bi bi-door-open',
          label: t(`${ASK}.rooms`),
          value: counted(`${PAGE}.shown.rooms`, kept.value.rooms_count, { zero: true }),
        },
      ]
    : [],
)
</script>

<style scoped>
.catalogue__add {
  justify-self: start;
}
</style>
