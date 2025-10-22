<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();
const code = ref('');
const name = ref('');
const loading = ref(false);
const referrals = ref([]);

const fetchReferrals = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    const res = await axios.get('http://127.0.0.1:8000/api/rider-referrals');
    referrals.value = res.data.data.data || res.data.data || res.data;
  } catch (err) {
    console.error('Failed to fetch referrals', err);
  }
};

const createCode = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
  const res = await axios.post('http://127.0.0.1:8000/api/rider-referrals', { code: code.value, name: name.value });
    toast.add({ severity: 'success', summary: 'Created', detail: 'Referral code created', life: 3000 });
    code.value = '';
  name.value = '';
  await fetchReferrals();
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to create referral code', life: 3000 });
  } finally { loading.value = false; }
};
</script>

<template>
  <div class="p-8 max-w-xl">
    <h2 class="text-2xl font-bold mb-4">Add Rider Referral Code</h2>
    <div class="mb-4">
      <input v-model="code" placeholder="Referral code" class="p-2 border rounded w-full mb-2" />
      <input v-model="name" placeholder="Referral name (for reference)" class="p-2 border rounded w-full" />
    </div>
    <button @click="createCode" :disabled="loading" class="bg-purple-600 text-white p-2 rounded">{{ loading ? 'Saving...' : 'Create' }}</button>

    <div class="mt-6">
      <h3 class="text-lg font-semibold mb-2">Existing Referral Codes</h3>
      <ul>
        <li v-for="r in referrals" :key="r.id" class="mb-1">
          <strong>{{ r.code }}</strong> <span class="text-sm text-gray-600">- {{ r.name || '—' }}</span>
        </li>
      </ul>
    </div>
  </div>
</template>
