<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();
const requests = ref([]);
const loading = ref(false);
const fileMap = ref({});

const token = localStorage.getItem('token');
if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
else delete axios.defaults.headers.common['Authorization'];

const load = async () => {
  loading.value = true;
  try {
    const res = await axios.get('/api/gcash/requests');
    requests.value = res.data;
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load requests' });
  } finally {
    loading.value = false;
  }
};

onMounted(load);

const onFileChange = (id, e) => {
  fileMap.value[id] = e.target.files[0];
};

const upload = async (id) => {
  const file = fileMap.value[id];
  if (!file) {
    toast.add({ severity: 'warn', summary: 'No file', detail: 'Please choose a QR image' });
    return;
  }
  const fd = new FormData();
  fd.append('qr', file);
  try {
    const res = await axios.post(`/api/gcash/requests/${id}/upload`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    toast.add({ severity: 'success', summary: 'Sent', detail: res.data.message });
    await load();
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Upload failed' });
  }
};
</script>

<template>
  <div class="p-6 max-w-4xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold mb-4">Pending GCash Requests</h2>
    <div v-if="loading">Loading…</div>
    <table v-else class="w-full table-auto">
      <thead>
        <tr>
          <th class="p-2">ID</th>
          <th class="p-2">Email</th>
          <th class="p-2">Order</th>
          <th class="p-2">Created</th>
          <th class="p-2">Action</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="r in requests" :key="r.id" class="border-t">
          <td class="p-2">{{ r.id }}</td>
          <td class="p-2">{{ r.email }}</td>
          <td class="p-2">{{ r.order_id || '-' }}</td>
          <td class="p-2">{{ new Date(r.created_at).toLocaleString() }}</td>
          <td class="p-2">
            <input type="file" accept="image/*" @change="onFileChange(r.id, $event)" />
            <button class="ml-2 bg-green-600 text-white px-3 py-1 rounded" @click="upload(r.id)">Upload & Send</button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
