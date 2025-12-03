<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();
const code = ref('');
const name = ref('');
const loading = ref(false);
const referrals = ref([]);
let pollInterval = null;

const fetchReferrals = async (showLoadingSpinner = true) => {
  try {
    if (showLoadingSpinner) {
      loading.value = true;
    }
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    const res = await axios.get('http://127.0.0.1:8000/api/rider-referrals');
    // FIXED: The API returns { status: 'success', data: [...] }
    referrals.value = res.data.data || [];
    console.log('Fetched referrals:', referrals.value); // Debug log
  } catch (err) {
    console.error('Failed to fetch referrals', err);
    if (showLoadingSpinner) {
      toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load referral codes', life: 3000 });
    }
  } finally {
    if (showLoadingSpinner) {
      loading.value = false;
    }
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

const getUsageStatus = (r) => {
  if (r.used && r.used_by) {
    return {
      status: 'Used',
      color: 'text-red-600 bg-red-50',
      badgeColor: 'bg-red-500'
    };
  }
  return {
    status: 'Available',
    color: 'text-green-600 bg-green-50',
    badgeColor: 'bg-green-500'
  };
};

// auto-fetch on mount and setup polling
onMounted(() => {
  fetchReferrals(); // Initial load with spinner
  
  // Poll backend every 5s without showing loading spinner
  pollInterval = setInterval(() => {
    fetchReferrals(false).catch(() => {/* silent */});
  }, 5000);
});

onUnmounted(() => {
  if (pollInterval) {
    clearInterval(pollInterval);
    pollInterval = null;
  }
});
</script>

<template>
  <div class="p-8 max-w-6xl">
    <h2 class="text-2xl font-bold mb-4">Add Rider Referral Code</h2>
    <div class="mb-4 space-y-3">
      <label class="block font-medium">Rider Code <span class="text-red-500">*</span></label>
      <input v-model="code" placeholder="Rider code" class="p-2 border rounded w-full" required />
      <div class="flex gap-2">
        <button type="button" @click="generateRandomCode" class="px-3 py-2 bg-gray-200 rounded text-sm">Generate Code</button>
      </div>
      <label class="block font-medium">Rider Code Name <span class="text-red-500">*</span></label>
      <input v-model="name" placeholder="Rider code name (for reference)" class="p-2 border rounded w-full" required />
      <button @click="createCode" :disabled="loading" class="bg-purple-600 text-white p-2 rounded w-full">
        {{ loading ? 'Saving...' : 'Create Referral Code' }}
      </button>
    </div>

    <div class="mt-6">
      <h3 class="text-lg font-semibold mb-2">Existing Referral Codes</h3>
      
      <!-- Only show loading on initial load or manual refresh -->
      <div v-if="loading && referrals.length === 0" class="text-center py-8 text-gray-500">
        Loading referral codes...
      </div>
      
      <div v-else class="overflow-auto rounded border">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50">
            <tr>
              <th class="p-2 text-left">ID</th>
              <th class="p-2 text-left">Code</th>
              <th class="p-2 text-left">Name</th>
              <th class="p-2 text-left">Status</th>
              <th class="p-2 text-left">Used By</th>
              <th class="p-2 text-left">Email</th>
              <th class="p-2 text-left">Contact</th>
              <th class="p-2 text-left">Created</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in referrals" :key="r.id" class="border-t hover:bg-gray-50">
              <td class="p-2">{{ r.id }}</td>
              <td class="p-2 font-mono font-semibold">{{ r.code }}</td>
              <td class="p-2">{{ r.name || '—' }}</td>
              <td class="p-2">
                <span 
                  :class="['px-2 py-1 rounded-full text-xs font-semibold', getUsageStatus(r).color]"
                >
                  <span :class="['inline-block w-2 h-2 rounded-full mr-1', getUsageStatus(r).badgeColor]"></span>
                  {{ getUsageStatus(r).status }}
                </span>
              </td>
              <td class="p-2">
                <span v-if="r.used_by" class="font-medium">{{ r.used_by.name }}</span>
                <span v-else class="text-gray-400">—</span>
              </td>
              <td class="p-2">
                <span v-if="r.used_by" class="text-blue-600">{{ r.used_by.email }}</span>
                <span v-else class="text-gray-400">—</span>
              </td>
              <td class="p-2">
                <span v-if="r.used_by">{{ r.used_by.contact }}</span>
                <span v-else class="text-gray-400">—</span>
              </td>
              <td class="p-2 text-gray-600">{{ createdAt(r) }}</td>
            </tr>
            <tr v-if="!referrals.length">
              <td class="p-2 text-center text-gray-500" colspan="8">No referral codes found.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
