<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import { useRouter } from 'vue-router';

const toast = useToast();
const router = useRouter();

const business_name = ref('');
const business_address = ref('');
const barangay = ref('');
const municipality = ref('');
const province = ref('');
const business_contact_no = ref('');
const loading = ref(false);

const createFarmer = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const payload = {
      business_name: business_name.value,
      business_address: business_address.value,
      barangay: barangay.value,
      municipality: municipality.value,
      province: province.value,
      business_contact_no: business_contact_no.value,
    };

    const res = await axios.post('http://127.0.0.1:8000/api/farmer-details', payload);
    toast.add({ severity: 'success', summary: 'Created', detail: 'Farmer detail created', life: 3000 });
    router.push('/admin/addstock');
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to create farmer detail', life: 3000 });
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-2xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Add Farmer Detail</h2>

    <div class="grid grid-cols-1 gap-4 mb-6">
      <input v-model="business_name" placeholder="Business name" class="p-2 border rounded" />
      <input v-model="business_address" placeholder="Business address" class="p-2 border rounded" />
      <input v-model="barangay" placeholder="Barangay" class="p-2 border rounded" />
      <input v-model="municipality" placeholder="Municipality" class="p-2 border rounded" />
      <input v-model="province" placeholder="Province" class="p-2 border rounded" />
      <input v-model="business_contact_no" placeholder="Contact no" class="p-2 border rounded" />
      <button @click="createFarmer" :disabled="loading" class="bg-green-600 text-white p-2 rounded">{{ loading ? 'Saving...' : 'Create Farmer' }}</button>
    </div>
  </div>
</template>
