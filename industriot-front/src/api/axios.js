import axios from 'axios';

const api = axios.create({
  baseURL: process.env.REACT_APP_API_URL || 'http://localhost:8000/api',
});

// Injecter automatiquement le token à chaque requête
api.interceptors.request.use(config => {
  const token = localStorage.getItem('token');
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  // Ajouter user_id aux requêtes GET
  const user = JSON.parse(localStorage.getItem('user') || 'null');
  if (user?.id && config.method === 'get') {
    config.params = { ...config.params, user_id: user.id };
  }

  return config;
});

export default api;