// resources/js/axios.js
import axios from 'axios';

const apiClient = axios.create({
  baseURL: 'https://mushroom.on-forge.com/api', // change if your backend runs elsewhere
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
});

export default apiClient;
