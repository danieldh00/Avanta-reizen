<script setup lang="ts">
import {
  CheckboxInput,
  DateInput,
  MoneyInput,
  MultiSelect,
  RichTextEditor,
  SelectInput,
  TextArea,
  TextInput,
  type SelectOption,
} from '@/components';
import { richTextPhotos } from '@/composables/richTextPhotos';
import { noInvalidAmounts, type InvalidAmounts, type TripForm } from './tripForm';

// The fields of an existing trip in four groups: the trip, the departure, the price and the gallery texts.
// The panel owns the form and saves it; this component only shows the fields and their errors.
const form = defineModel<TripForm>({ required: true });
const invalidAmounts = defineModel<InvalidAmounts>('invalidAmounts', { default: noInvalidAmounts });

defineProps<{
  fieldError: (field: string) => string | undefined;
  guideOptions: readonly SelectOption[];
  categoryOptions: readonly SelectOption[];
}>();
</script>

<template>
  <section class="trip-fields" aria-labelledby="trip-fields-trip">
    <h3 id="trip-fields-trip" class="trip-fields__title">Reis</h3>
    <TextInput v-model="form.title" label="Titel" required :maxlength="200" :error="fieldError('title')" />
    <TextInput
      v-model="form.slug"
      label="Adres"
      help="De pagina wordt /reis/<adres>/. Leeg laten maakt het uit de titel."
      :maxlength="80"
      :error="fieldError('slug')"
    />
    <TextInput v-model="form.tagline" label="Ondertitel" :maxlength="300" :error="fieldError('tagline')" />
    <TextArea v-model="form.summary" label="Samenvatting" :maxlength="1000" :error="fieldError('summary')" />
    <RichTextEditor
      v-model="form.body_html"
      label="Reistekst"
      :photos="richTextPhotos"
      :error="fieldError('body_html')"
    />
    <MultiSelect
      v-model="form.category_ids"
      label="Reistypes en landen"
      :options="categoryOptions"
      :max="50"
      placeholder="Zoek een reistype of land"
      :error="fieldError('category_ids')"
    />
    <SelectInput
      v-model="form.guide_id"
      label="Reisleider"
      :options="guideOptions"
      placeholder="Nog geen reisleider"
      help="Nog niet bekend? Laat leeg; de site toont dan 'reisleider volgt'."
      :error="fieldError('guide_id')"
    />
    <CheckboxInput v-model="form.published" label="Online op de site" :error="fieldError('published')" />
    <CheckboxInput v-model="form.is_new" label="Nieuw" :error="fieldError('is_new')" />
  </section>

  <section class="trip-fields" aria-labelledby="trip-fields-departure">
    <h3 id="trip-fields-departure" class="trip-fields__title">Vertrek</h3>
    <DateInput v-model="form.departure_date" label="Vertrekdatum" required :error="fieldError('departure_date')" />
    <TextInput v-model="form.trip_code" label="Reiscode" :maxlength="30" :error="fieldError('trip_code')" />
    <TextInput
      v-model="form.duration_label"
      label="Duur"
      help="Zoals op de site, bijvoorbeeld 15 dagen."
      :maxlength="60"
      :error="fieldError('duration_label')"
    />
    <TextInput v-model="form.duration_days" label="Aantal dagen" :error="fieldError('duration_days')" />
    <TextInput v-model="form.capacity" label="Plaatsen" :error="fieldError('capacity')" />
    <TextInput
      v-model="form.status_label"
      label="Statustekst"
      help="Bijvoorbeeld Nog 3 plaatsen."
      :maxlength="100"
      :error="fieldError('status_label')"
    />
    <CheckboxInput v-model="form.guaranteed" label="Gaat zeker door" :error="fieldError('guaranteed')" />
    <CheckboxInput v-model="form.fully_booked" label="Vol" :error="fieldError('fully_booked')" />
  </section>

  <section class="trip-fields" aria-labelledby="trip-fields-price">
    <h3 id="trip-fields-price" class="trip-fields__title">Prijs</h3>
    <MoneyInput
      v-model="form.price_cents"
      v-model:invalid="invalidAmounts.price_cents"
      label="Prijs"
      :error="fieldError('price_cents')"
    />
    <MoneyInput
      v-model="form.old_price_cents"
      v-model:invalid="invalidAmounts.old_price_cents"
      label="Oude prijs"
      :error="fieldError('old_price_cents')"
    />
    <DateInput v-model="form.offer_until" label="Aanbieding tot" :error="fieldError('offer_until')" />
    <MoneyInput
      v-model="form.extra_costs_cents"
      v-model:invalid="invalidAmounts.extra_costs_cents"
      label="Extra kosten"
      :error="fieldError('extra_costs_cents')"
    />
    <MoneyInput
      v-model="form.deposit_cents"
      v-model:invalid="invalidAmounts.deposit_cents"
      label="Aanbetaling"
      :error="fieldError('deposit_cents')"
    />
    <TextArea
      v-model="form.price_note"
      label="Toelichting op de prijs"
      :maxlength="500"
      :error="fieldError('price_note')"
    />
  </section>

  <section class="trip-fields" aria-labelledby="trip-fields-gallery">
    <h3 id="trip-fields-gallery" class="trip-fields__title">Galerij</h3>
    <TextInput
      v-model="form.gallery_title"
      label="Titel van de galerij"
      :maxlength="120"
      :error="fieldError('gallery_title')"
    />
    <TextInput
      v-model="form.gallery_subtitle"
      label="Ondertitel van de galerij"
      :maxlength="120"
      :error="fieldError('gallery_subtitle')"
    />
  </section>
</template>

<style scoped>
.trip-fields {
  display: grid;
  gap: 1rem;
}
.trip-fields + .trip-fields {
  padding-top: 1rem;
  border-top: 1px solid var(--av-line);
}
.trip-fields__title {
  margin: 0;
  font-size: 16px;
  color: var(--av-ink);
}
</style>
