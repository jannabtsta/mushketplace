<script setup>
import { ref, computed, watch } from 'vue';
import { useRouter } from 'vue-router';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const router = useRouter();
const toast = useToast();

const submitting = ref(false);

const form = ref({
  vehicle_type: '',
  vehicle_model: '',
  vehicle_color: '',
  vehicle_capacity_kilo: '',
  license_no: ''
});

const setAuth = () => {
  const t = localStorage.getItem('token');
  if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
  else delete axios.defaults.headers.common['Authorization'];
};

const vehicleTypes = [
  { label: 'Motorcycle', value: 'motorcycle' },
  { label: 'Sedan', value: 'sedan' },
  { label: 'SUV', value: 'suv' },
  { label: 'Van', value: 'van' },
];

const vehicleColors = [
  { label: 'Black', value: 'Black' },
  { label: 'White', value: 'White' },
  { label: 'Silver', value: 'Silver' },
  { label: 'Gray', value: 'Gray' },
  { label: 'Blue', value: 'Blue' },
  { label: 'Red', value: 'Red' },
];

const capacityMap = {
  motorcycle: 10,
  sedan: 100,
  suv: 250,
  van: 400
};

const isMoto = computed(() => String(form.value.vehicle_type || '').toLowerCase() === 'motorcycle');
const plateMaxLen = computed(() => (isMoto.value ? 6 : 8));
const platePlaceholder = computed(() => (isMoto.value ? '123ABC' : 'ABC 1234'));

const licenseRegexMoto = /^[0-9]{3}[A-Z]{3}$/;
const licenseRegexCar = /^[A-Z]{3}\s[0-9]{4}$/;

const plateTouched = ref(false);
const plateValid = computed(() => {
  const v = String(form.value.license_no || '').toUpperCase();
  return isMoto.value ? licenseRegexMoto.test(v) : licenseRegexCar.test(v);
});

const onLicenseInput = (e) => {
  plateTouched.value = true;
  const raw = String(e.target.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  if (isMoto.value) {
    const digits = raw.replace(/[^0-9]/g, '').slice(0, 3);
    const letters = raw.replace(/[^A-Z]/g, '').slice(0, 3);
    form.value.license_no = (digits + letters).slice(0, 6);
  } else {
    const letters = raw.replace(/[^A-Z]/g, '').slice(0, 3);
    const numbers = raw.replace(/[^0-9]/g, '').slice(0, 4);
    form.value.license_no = (letters + (letters.length === 3 ? ' ' : '') + numbers).slice(0, 8);
  }
};

watch(() => form.value.vehicle_type, () => {
  form.value.license_no = '';
  plateTouched.value = false;
  const cap = capacityMap[String(form.value.vehicle_type || '').toLowerCase()];
  form.value.vehicle_capacity_kilo = cap != null ? String(cap) : '';
});

const submit = async () => {
  if (!plateValid.value) {
    toast.add({ severity: 'error', summary: 'Invalid plate', detail: 'Please enter a valid plate format.' });
    return;
  }
  submitting.value = true;
  try {
    setAuth();
    await axios.post('http://127.0.0.1:8000/api/rider/profile/complete', {
      vehicle_type: form.value.vehicle_type,
      vehicle_model: form.value.vehicle_model,
      vehicle_color: form.value.vehicle_color,
      license_no: form.value.license_no,
      vehicle_capacity_kilo: Number(form.value.vehicle_capacity_kilo || 0),
    });

    // NEW: show required warning + set flag for profile page banner
    localStorage.setItem('force_password_change', 'true');
    toast.add({ severity: 'warn', summary: 'Warning', detail: 'please update your password', life: 4000 });

    // keep your flow: continue to rider dashboard after a short delay so toast is visible
    setTimeout(() => router.push({ name: 'riderDashboard' }), 600);
  } catch (e) {
    const msg = e.response?.data?.message || 'Failed to save rider details';
    toast.add({ severity: 'error', summary: 'Error', detail: msg });
  } finally {
    submitting.value = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold mb-2">Complete Rider Details</h2>
    <p class="text-sm text-gray-600 mb-6">Please complete your vehicle details before accessing the Rider Dashboard.</p>

    <div class="space-y-4">
      <div>
        <label class="block font-medium mb-1">Vehicle Type</label>
        <Select v-model="form.vehicle_type" :options="vehicleTypes" optionLabel="label" optionValue="value" placeholder="Select Vehicle Type" class="w-full" />
      </div>

      <div>
        <label class="block font-medium mb-1">Vehicle Model</label>
        <InputText v-model="form.vehicle_model" class="w-full" />
      </div>

      <div>
        <label class="block font-medium mb-1">Vehicle Color</label>
        <Select v-model="form.vehicle_color" :options="vehicleColors" optionLabel="label" optionValue="value" placeholder="Select Vehicle Color" class="w-full" />
      </div>

      <div>
        <label class="block font-medium mb-1">Vehicle Capacity (kg)</label>
        <InputText v-model="form.vehicle_capacity_kilo" type="number" class="w-full" readonly />
      </div>

      <div>
        <label class="block font-medium mb-1">Plate Number</label>
        <InputText
          v-model="form.license_no"
          class="w-full"
          :placeholder="platePlaceholder"
          :maxlength="plateMaxLen"
          @input="onLicenseInput"
          :class="{ 'p-invalid': plateTouched && form.license_no && !plateValid }"
        />
        <small v-if="plateTouched && form.license_no && !plateValid" class="text-red-600">
          {{ isMoto ? 'Use 123ABC' : 'Use ABC 1234' }}
        </small>
      </div>

      <Button label="Save & Continue" class="w-full" :disabled="submitting" @click="submit" />
    </div>

    <Dialog v-model:visible="submitting" modal :closable="false" header="Processing">
      <div class="flex justify-center p-6">
        <ProgressSpinner strokeWidth="4" style="width:48px;height:48px" />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
.p-invalid { border-color: #f87171 !important; }
</style>
