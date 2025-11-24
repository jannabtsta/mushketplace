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

const generateRandomCode = () => {
  // 8-char uppercase alphanumeric (no confusing chars)
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  let out = '';
  for (let i = 0; i < 8; i++) out += chars[Math.floor(Math.random() * chars.length)];
  code.value = out;
};

const createdAt = (r) => r.created_at ? new Date(r.created_at).toLocaleString() : '—';

// auto-fetch on mount
fetchReferrals();
</script>

<template>
  <div class="p-8 max-w-xl">
    <h2 class="text-2xl font-bold mb-4">Add Rider Referral Code</h2>
    <div class="mb-4 space-y-3">
      <label class="block font-medium">Rider Code <span class="text-red-500">*</span></label>
      <input v-model="code" placeholder="Rider code" class="p-2 border rounded w-full" required />
      <div class="flex gap-2">
        <button type="button" @click="generateRandomCode" class="px-3 py-2 bg-gray-200 rounded text-sm">Generate Code</button>
        <button type="button" @click="fetchReferrals" class="px-3 py-2 bg-gray-100 rounded text-sm">Refresh</button>
      </div>
      <label class="block font-medium">Rider Code Name <span class="text-red-500">*</span></label>
      <input v-model="name" placeholder="Rider code name (for reference)" class="p-2 border rounded w-full" required />
      <button @click="createCode" :disabled="loading" class="bg-purple-600 text-white p-2 rounded w-full">
        {{ loading ? 'Saving...' : 'Create Referral Code' }}
      </button>
    </div>

    <div class="mt-6">
      <h3 class="text-lg font-semibold mb-2">Existing Referral Codes</h3>
      <div class="overflow-auto rounded border">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50">
            <tr>
              <th class="p-2 text-left">ID</th>
              <th class="p-2 text-left">Code</th>
              <th class="p-2 text-left">Name</th>
              <th class="p-2 text-left">Created</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in referrals" :key="r.id" class="border-t">
              <td class="p-2">{{ r.id }}</td>
              <td class="p-2 font-mono">{{ r.code }}</td>
              <td class="p-2">{{ r.name || '—' }}</td>
              <td class="p-2">{{ createdAt(r) }}</td>
            </tr>
            <tr v-if="!referrals.length">
              <td class="p-2 text-center" colspan="4">No referral codes found.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
