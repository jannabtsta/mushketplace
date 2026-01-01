<script setup>
// Copied from AdminsManagement.vue; endpoints + labels adjusted for riders
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const toast = useToast();

const riders = ref([]);
const email = ref('');
const name = ref('');
const loading = ref(false);
const listLoading = ref(false);

// CHANGED: set auth header per request (token may change)
const setAuth = () => {
  const t = localStorage.getItem('token');
  if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
  else delete axios.defaults.headers.common['Authorization'];
};

const loadRiders = async () => {
  listLoading.value = true;
  try {
    setAuth();
    const res = await axios.get('http://127.0.0.1:8000/api/riders');
    riders.value = (res.data || []);
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load riders' });
  } finally {
    listLoading.value = false;
  }
};

onMounted(() => {
  loadRiders();
});

const invite = async () => {
  const e = String(email.value || '').trim();
  if (!e) {
    toast.add({ severity: 'warn', summary: 'Missing email', detail: 'Please enter an email' });
    return;
  }

  try {
    loading.value = true;
    setAuth();
    const payload = { email: e, name: String(name.value || '').trim() || null };
    const res = await axios.post('http://127.0.0.1:8000/api/riders/invite', payload);
    toast.add({ severity: 'success', summary: 'Invited', detail: res.data.message });
    email.value = '';
    name.value = '';
    await loadRiders();
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: err.response?.data?.message || 'Failed to invite rider' });
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-3xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6">Rider Management (Superadmin)</h2>

    <div class="mb-6">
      <h3 class="font-semibold">Invite Rider</h3>
      <div class="grid gap-2 mt-2">
        <input v-model="email" placeholder="Email" class="p-2 border rounded" />
        <input v-model="name" placeholder="Name (optional)" class="p-2 border rounded" />
        <button @click="invite" :disabled="loading" class="bg-blue-600 text-white px-4 py-2 rounded">
          {{ loading ? 'Inviting...' : 'Invite' }}
        </button>
      </div>
    </div>

    <div>
      <h3 class="font-semibold">Existing Riders</h3>
      <table class="w-full mt-3 border-collapse">
        <thead>
          <tr class="text-left">
            <th class="p-2">Rider ID</th>
            <th class="p-2">Name</th>
            <th class="p-2">Email</th>
            <th class="p-2">Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in riders" :key="r.rider_id || r.id" class="border-t">
            <td class="p-2">{{ r.rider_id || r.id }}</td>
            <td class="p-2">{{ r.name || '-' }}</td>
            <td class="p-2">{{ r.email || '-' }}</td>
            <td class="p-2">{{ r.status || '-' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <Dialog :visible="loading || listLoading" modal :closable="false" header="Processing">
    <div class="flex justify-center p-6">
      <ProgressSpinner strokeWidth="4" style="width:48px;height:48px" />
    </div>
  </Dialog>
</template>
