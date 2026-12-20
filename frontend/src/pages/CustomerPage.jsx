import { useEffect, useState } from 'react';
import { apiRequest } from '../api';

const POLL_MS = 4000;
const TICKET_KEY = 'customer_ticket_id';

const STATUS_MESSAGES = {
  waiting: (ticket) =>
    ticket.ahead === 0
      ? 'You are next!'
      : `${ticket.ahead} customer${ticket.ahead === 1 ? '' : 's'} ahead of you.`,
  serving: () => "It's your turn! Please proceed to the counter.",
  completed: () => 'Service completed. Thank you!',
  skipped: () => 'Your ticket was skipped. Please take a new ticket.',
};

export default function CustomerPage() {
  const [name, setName] = useState('');
  const [ticketId, setTicketId] = useState(() => {
    const saved = localStorage.getItem(TICKET_KEY);
    return saved ? Number(saved) : null;
  });
  const [ticket, setTicket] = useState(null);
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    if (!ticketId) return;

    let cancelled = false;

    const load = async () => {
      try {
        const { data } = await apiRequest(`/tickets/${ticketId}`);
        if (!cancelled) {
          setTicket(data);
          setError('');
        }
      } catch (err) {
        if (cancelled) return;

        if (err.status === 404) {
          localStorage.removeItem(TICKET_KEY);
          setTicketId(null);
          setTicket(null);
          setError('Your ticket was not found. Please take a new ticket.');
        } else {
          setError('Could not refresh your ticket. Retrying...');
        }
      }
    };

    load();
    const interval = setInterval(load, POLL_MS);

    return () => {
      cancelled = true;
      clearInterval(interval);
    };
  }, [ticketId]);

  async function handleSubmit(event) {
    event.preventDefault();
    setSubmitting(true);
    setError('');

    try {
      const { data } = await apiRequest('/tickets', {
        method: 'POST',
        body: { customer_name: name },
      });

      localStorage.setItem(TICKET_KEY, String(data.id));
      setTicketId(data.id);
      setTicket(data);
      setName('');
    } catch (err) {
      setError(err.data?.errors?.customer_name?.[0] ?? err.message);
    } finally {
      setSubmitting(false);
    }
  }

  function takeNewTicket() {
    localStorage.removeItem(TICKET_KEY);
    setTicketId(null);
    setTicket(null);
    setError('');
  }

  if (ticketId && !ticket) {
    return (
      <div className="card">
        <p>Loading your ticket...</p>
        {error && <p className="error">{error}</p>}
      </div>
    );
  }

  if (ticket) {
    const message = STATUS_MESSAGES[ticket.status]?.(ticket) ?? '';

    return (
      <div className="card">
        <p className="muted">Your ticket number</p>
        <p className="ticket-number">#{ticket.number}</p>
        <p>{ticket.customer_name}</p>
        <p>
          Status: <span className={`badge ${ticket.status}`}>{ticket.status}</span>
        </p>
        {ticket.status === 'waiting' && (
          <p>
            Customers ahead: <strong>{ticket.ahead}</strong>
          </p>
        )}
        <p>{message}</p>
        <p className="muted">
          This page updates automatically every {POLL_MS / 1000} seconds.
        </p>
        <button type="button" onClick={takeNewTicket}>
          Take a new ticket
        </button>
        {error && <p className="error">{error}</p>}
      </div>
    );
  }

  return (
    <div className="card">
      <h1>Take a ticket</h1>
      <form onSubmit={handleSubmit}>
        <input
          type="text"
          placeholder="Your name"
          value={name}
          onChange={(event) => setName(event.target.value)}
          maxLength={100}
          required
        />{' '}
        <button type="submit" disabled={submitting}>
          {submitting ? 'Please wait...' : 'Get Ticket'}
        </button>
      </form>
      {error && <p className="error">{error}</p>}
    </div>
  );
}