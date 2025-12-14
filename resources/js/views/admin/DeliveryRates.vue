<script setup>
import { ref, reactive } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';

const toast = useToast();
const form = reactive({ base_rate: 49, per_km_rate: 6 });
const loading = ref(false);
const saving = ref(false);
const lastUpdated = ref(null);

const auth = () => {
  const token = localStorage.getItem('token');
  if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
  else delete axios.defaults.headers.common['Authorization'];
};

const loadRates = async () => {
  try {
    loading.value = true;
    auth();
    const res = await axios.get('https://mushroom.on-forge.com/api/admin/delivery-rates');
    form.base_rate = Number(res.data?.base_rate ?? 49);
    form.per_km_rate = Number(res.data?.per_km_rate ?? 6);
    lastUpdated.value = res.data?.updated_at ? new Date(res.data.updated_at).toLocaleString() : null;
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load delivery rates', life: 3000 });
  } finally {
    loading.value = false;
  }
};

const saveRates = async () => {
  try {
    saving.value = true;
    auth();
    await axios.put('https://mushroom.on-forge.com/api/admin/delivery-rates', {
      base_rate: form.base_rate,
      per_km_rate: form.per_km_rate
    });
    toast.add({ severity: 'success', summary: 'Saved', detail: 'Delivery rates updated', life: 2500 });
    await loadRates();
  } catch (e) {
    const msg = e.response?.data?.message || 'Failed to update rates';
    toast.add({ severity: 'error', summary: 'Error', detail: msg, life: 3000 });
  } finally {
    saving.value = false;
  }
};

loadRates();
</script>

<template>
  <div class="p-6 max-w-3xl mx-auto bg-white rounded-2xl shadow mt-10">
    <h2 class="text-2xl font-bold mb-4">Delivery Rates</h2>
    <p class="text-sm text-gray-600 mb-6">
      Configure the base fee and peso-per-kilometer used for all new orders.
      <span v-if="lastUpdated">Last updated: {{ lastUpdated }}</span>
    </p>

    <div class="space-y-5">
      <div>
        <label class="font-semibold block mb-2">Base Rate (₱)</label>
        <InputNumber v-model="form.base_rate" mode="currency" currency="PHP" class="w-full" :disabled="loading || saving" />
      </div>
      <div>
        <label class="font-semibold block mb-2">Peso per Kilometer (₱/km)</label>
        <InputNumber v-model="form.per_km_rate" mode="currency" currency="PHP" class="w-full" :disabled="loading || saving" />
      </div>
    </div>

    <div class="mt-8 flex gap-3 justify-end">
      <Button label="Reset" severity="secondary" :disabled="loading || saving" @click="loadRates" />
      <Button label="Save Changes" :loading="saving" @click="saveRates" />
    </div>
  </div>
</template>
