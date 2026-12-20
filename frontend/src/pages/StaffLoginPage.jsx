import { useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { apiRequest, getToken, setToken } from '../api';

export default function StaffLoginPage() {
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  if (getToken()) {
    return <Navigate to="/staff" replace />;
  }

  async function handleSubmit(event) {
    event.preventDefault();
    setSubmitting(true);
    setError('');

    try {
      const { data } = await apiRequest('/login', {
        method: 'POST',
        body: { email, password },
      });

      setToken(data.token);
      navigate('/staff', { replace: true });
    } catch (err) {
      setError(err.data?.errors?.email?.[0] ?? err.message);
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="card" style={{ maxWidth: 420 }}>
      <h1>Staff Login</h1>
      <form onSubmit={handleSubmit}>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
          <input
            type="email"
            placeholder="Email"
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            required
            autoFocus
          />
          <input
            type="password"
            placeholder="Password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
            required
          />
          <button type="submit" disabled={submitting}>
            {submitting ? 'Signing in...' : 'Login'}
          </button>
        </div>
      </form>
      {error && <p className="error">{error}</p>}
    </div>
  );
}