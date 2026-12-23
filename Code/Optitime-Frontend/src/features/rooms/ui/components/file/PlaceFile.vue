<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create.${editor.kind}`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}.${editor.kind}`)"
    :icon="KIND_ICONS[editor.kind]"
    :part-of="partOf"
    :parts="parts"
    :start-part="editor.part"
    :title="localName({ ...editor.draft, code: '' }) || t(`${KEY}.untitled.${editor.kind}`)"
  >
    <template #chips>
      <span v-if="editor.draft.code" class="re__chip" dir="ltr">{{ editor.draft.code }}</span>
      <span v-if="where" class="re__chip">{{ where }}</span>
    </template>

    <template #campus><CampusPart :editor="editor" /></template>
    <template #building><BuildingPart :editor="editor" /></template>
    <template #basics><RoomBasics :editor="editor" /></template>
    <template #seats><RoomSeats :editor="editor" /></template>
    <template #place><RoomPlace :editor="editor" /></template>
    <template #use><RoomUse :editor="editor" /></template>
    <template #features><RoomFeaturesPart :editor="editor" /></template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import BuildingPart from '@/features/rooms/ui/components/file/BuildingPart.vue'
import CampusPart from '@/features/rooms/ui/components/file/CampusPart.vue'
import RoomBasics from '@/features/rooms/ui/components/file/RoomBasics.vue'
import RoomFeaturesPart from '@/features/rooms/ui/components/file/RoomFeaturesPart.vue'
import RoomPlace from '@/features/rooms/ui/components/file/RoomPlace.vue'
import RoomSeats from '@/features/rooms/ui/components/file/RoomSeats.vue'
import RoomUse from '@/features/rooms/ui/components/file/RoomUse.vue'
import { localName } from '@/lib/names'

/**
 * A campus's, building's or room's file, to make or change it: a campus and
 * a building in one part, a room in five, from what it is to what it offers.
 */
const KEY = 'pages.roomsManagement.file'
const ROOM_PARTS = ['basics', 'seats', 'place', 'use', 'features']
/** Where each of a room's fields is, for the part a mistake is said on. */
const FIELDS = {
  seats: ['capacity', 'exam_capacity', 'seat_rows', 'seat_columns'],
  place: ['building_id', 'floor', 'location_ar', 'location_en', 'notes_ar', 'notes_en'],
  use: ['status', 'is_schedulable', 'is_bookable', 'is_accessible'],
  features: ['features'],
}

const props = defineProps({
  /** The reactive object usePlaceEditor returns. */
  editor: { type: Object, required: true },
})

const { t } = useI18n()
const { campuses, buildings } = usePlaces()

const parts = computed(() =>
  (props.editor.kind === 'room' ? ROOM_PARTS : [props.editor.kind]).map((key) => ({
    key,
    label: t(`${KEY}.parts.${key}`),
  })),
)
const partOf = (field) =>
  props.editor.kind === 'room'
    ? (Object.keys(FIELDS).find((part) => FIELDS[part].includes(field)) ?? 'basics')
    : props.editor.kind

/** Where it stands, as its file is filled: a building's campus, a room's building. */
const where = computed(() => {
  const { kind, draft } = props.editor
  const row =
    kind === 'building'
      ? campuses.value.find((campus) => campus.id === draft.campus_id)
      : kind === 'room' && buildings.value.find((building) => building.id === draft.building_id)
  return row ? localName(row) : ''
})
</script>
