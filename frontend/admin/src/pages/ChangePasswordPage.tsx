import { FormEvent, useState } from 'react';
import { Navigate, useNavigate } from 'react-router-dom';
import { KeyRound } from 'lucide-react';
import { useAuth } from '../auth/useAuth';
import { Button } from '../shared/components/ui/Button';
import { Card } from '../shared/components/ui/Card';

export function ChangePasswordPage() {
  const auth = useAuth();
  const navigate = useNavigate();
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  if (!auth.user?.mustChangePassword) {
    return <Navigate to="/admin/dashboard" replace />;
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setIsSubmitting(true);

    const form = new FormData(event.currentTarget);

    try {
      await auth.changePassword({
        current_password: String(form.get('current_password') ?? ''),
        new_password: String(form.get('new_password') ?? ''),
        new_password_confirmation: String(form.get('new_password_confirmation') ?? ''),
      });
      navigate('/admin/dashboard', { replace: true });
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Nao foi possivel alterar a senha.');
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <div className="mx-auto flex min-h-[calc(100vh-5rem)] max-w-md items-center">
      <Card className="w-full p-6">
        <div className="mb-6 flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-md bg-accent text-white">
            <KeyRound className="h-5 w-5" aria-hidden="true" />
          </div>
          <div>
            <h1 className="text-xl font-semibold text-ink">Trocar senha</h1>
            <p className="text-sm text-slate-600">Atualizacao obrigatoria da senha administrativa</p>
          </div>
        </div>

        {error ? <p className="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-danger">{error}</p> : null}

        <form className="space-y-4" onSubmit={handleSubmit}>
          <label className="block">
            <span className="text-sm font-medium text-ink">Senha atual</span>
            <input
              className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 outline-none focus:border-accent"
              type="password"
              name="current_password"
              autoComplete="current-password"
              required
            />
          </label>

          <label className="block">
            <span className="text-sm font-medium text-ink">Nova senha</span>
            <input
              className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 outline-none focus:border-accent"
              type="password"
              name="new_password"
              autoComplete="new-password"
              minLength={12}
              required
            />
          </label>

          <label className="block">
            <span className="text-sm font-medium text-ink">Confirmar nova senha</span>
            <input
              className="mt-1 h-10 w-full rounded-md border border-border bg-white px-3 outline-none focus:border-accent"
              type="password"
              name="new_password_confirmation"
              autoComplete="new-password"
              minLength={12}
              required
            />
          </label>

          <Button className="w-full" type="submit" disabled={isSubmitting}>
            {isSubmitting ? 'Alterando...' : 'Alterar senha'}
          </Button>
        </form>
      </Card>
    </div>
  );
}
