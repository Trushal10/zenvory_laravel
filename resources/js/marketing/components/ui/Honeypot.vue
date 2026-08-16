<script setup>
/**
 * The spam trap both public forms carry.
 *
 * A real visitor never fills this in: it is pulled out of the layout, out of the
 * tab order, and hidden from assistive technology. A form-spam bot fills every
 * input it can find a name for, and `company_website` is a name they look for.
 *
 * The check is on the SERVER (StoreLeadRequest / SubscribeGuidesRequest reject a
 * non-empty value), not here. That matters: a bot that reads the JavaScript can
 * see a client-side check and skip the field, but it cannot see a rule that only
 * runs after the POST — and a filled trap comes back as an ordinary 422, the
 * same shape a mistyped email gets, so the response teaches it nothing either.
 *
 * `position:absolute` + `left:-9999px` rather than `display:none` or `hidden`,
 * deliberately: the cheapest bots skip inputs whose computed style is none, and
 * this one should look reachable to them. `aria-hidden` plus `tabindex="-1"`
 * keeps it away from every real user regardless.
 */
defineProps({
  modelValue: { type: String, default: '' },
});

defineEmits(['update:modelValue']);
</script>

<template>
  <div aria-hidden="true" class="absolute left-[-9999px] top-auto h-px w-px overflow-hidden">
    <label for="company_website">Company website</label>
    <input
      id="company_website"
      type="text"
      name="company_website"
      tabindex="-1"
      autocomplete="off"
      :value="modelValue"
      @input="$emit('update:modelValue', $event.target.value)"
    />
  </div>
</template>
