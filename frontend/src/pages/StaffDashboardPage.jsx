import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { apiRequest, clearToken } from '../api';

const POLL_MS = 4000;
const EMPTY = { waiting: [], serving: [], completed: [], skipped: [] };

export default function StaffDashboardPage() {
  const navigate = useNavigate();
  const [tickets, setTickets] = useState(EMPTY);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let cancelled = false;

    const poll = async () => {
      try {
        const { data } = await apiRequest('/staff/tickets', { auth: true });
        if (cancelled) return;

        setTickets(data);
        setError('');
      } catch (err) {
        if (cancelled) return;

        if (err.status === 401) {
          clearToken();
          navigate('/staff/login', { replace: true });
          return;
        }

        setError(err.message);
      }
    };

    poll();
    const interval = setInterval(poll, POLL_MS);

    return () => {
      cancelled = true;
      clearInterval(interval);
    };
  }, [navigate]);

  async function loadTickets() {
    try {
      const { data } = await apiRequest('/staff/tickets', { auth: true });
      setTickets(data);
      setError('');
    } catch (err) {
      if (err.status === 401) {
        clearToken();
        navigate('/staff/login', { replace: true });
        return;
      }

      setError(err.message);
    }
  }

  async function runAction(action) {
    setBusy(true);
    setError('');

    try {
      await action();
      await loadTickets();
    } catch (err) {
      if (err.status === 401) {
        clearToken();
        navigate('/staff/login', { replace: true });
        return;
      }

      setError(err.message);
    } finally {
      setBusy(false);
    }
  }

  function handleCallNext() {
    return runAction(() =>
      apiRequest('/staff/tickets/call-next', { method: 'POST', auth: true }),
    );
  }

  function handleComplete(id) {
    return runAction(() =>
      apiRequest(`/staff/tickets/${id}/complete`, { method: 'POST', auth: true }),
    );
  }

  function handleSkip(id) {
    return runAction(() =>
      apiRequest(`/staff/tickets/${id}/skip`, { method: 'POST', auth: true }),
    );
  }

  async function handleLogout() {
    try {
      await apiRequest('/logout', { method: 'POST', auth: true });
    } catch {
      // even if logout fails, clear local state
    }
    clearToken();
    navigate('/staff/login', { replace: true });
  }

  const serving = tickets.serving[0] ?? null;
  const canCallNext = !serving && tickets.waiting.length > 0;

  return (
    <div>
      <div
        style={{
          display: 'flex',
          justifyContent: 'space-between',
          alignItems: 'center',
          marginTop: 8,
        }}
      >
        <h1 style={{ margin: 0 }}>Staff Dashboard</h1>
        <div className="actions" style={{ marginTop: 0 }}>
          <button type="button" onClick={handleCallNext} disabled={busy || !canCallNext}>
            Call Next
          </button>
          <button
            type="button"
            onClick={handleLogout}
            disabled={busy}
            style={{ background: '#6b7280' }}
          >
            Logout
          </button>
        </div>
      </div>

      {error && <p className="error">{error}</p>}
      <p className="muted">Updates automatically every {POLL_MS / 1000} seconds.</p>

      {serving && (
        <div className="card">
          <p className="muted">Now serving</p>
          <p className="ticket-number">#{serving.number}</p>
          <p>{serving.customer_name}</p>
          <div className="actions">
            <button type="button" onClick={() => handleComplete(serving.id)} disabled={busy}>
              Mark Completed
            </button>
            <button
              type="button"
              onClick={() => handleSkip(serving.id)}
              disabled={busy}
              style={{ background: '#b45309' }}
            >
              Skip
            </button>
          </div>
        </div>
      )}

      <div className="grid">
        <TicketColumn title="Waiting" tickets={tickets.waiting} />
        <TicketColumn title="Serving" tickets={tickets.serving} />
        <TicketColumn title="Completed" tickets={tickets.completed} />
        <TicketColumn title="Skipped" tickets={tickets.skipped} />
      </div>
    </div>
  );
}

function TicketColumn({ title, tickets }) {
  return (
    <div className="col">
      <h2>
        {title} ({tickets.length})
      </h2>
      {tickets.length === 0 && <p className="muted">No tickets</p>}
      {tickets.map((ticket) => (
        <div className="ticket-row" key={ticket.id}>
          <strong>#{ticket.number}</strong> {ticket.customer_name}
        </div>
      ))}
    </div>
  );
}