import { useRef, type FormEvent } from 'react';
import { Navigate, useNavigate, useSearchParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { Button } from '@/shared/ui/Button';
import { TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, useFormValues } from '@/shared/ui/forms';
import { Banner, LoadingState } from '@/shared/ui/states';

import { safeNextPath, useLogin, useSession } from './session';

export function LoginPage() {
    const session = useSession();
    const login = useLogin();
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const form = useRef<HTMLFormElement>(null);
    const { values, set } = useFormValues({ email: '', password: '' });

    const next = safeNextPath(searchParams.get('next'));

    if (session.isPending) {
        return <LoadingState />;
    }

    if (session.data) {
        return <Navigate to={next} replace />;
    }

    const errors = fieldErrorsOf(login.error);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        login.mutate(values, {
            onSuccess: () => void navigate(next, { replace: true }),
            onError: () => focusFirstInvalid(form.current),
        });
    }

    return (
        <main className="flex min-h-dvh items-center justify-center bg-slate-50 px-4 py-10">
            <div className="w-full max-w-sm">
                <h1 className="text-center text-3xl font-semibold text-slate-900">Taller</h1>
                <p className="mt-1 text-center text-slate-600">Hojalatería y pintura</p>

                <form
                    ref={form}
                    onSubmit={submit}
                    noValidate
                    className="mt-8 space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
                >
                    {isApiError(login.error, 429) && (
                        <Banner tone="error">Demasiados intentos. Espera un minuto y vuelve a intentar.</Banner>
                    )}
                    {login.error !== null && !isApiError(login.error, 422) && !isApiError(login.error, 429) && (
                        <Banner tone="error">
                            {isApiError(login.error) ? (login.error.detail ?? login.error.title) : 'No se pudo iniciar sesión.'}
                        </Banner>
                    )}

                    <TextField
                        name="email"
                        label="Correo"
                        type="email"
                        autoComplete="username"
                        autoCapitalize="none"
                        inputMode="email"
                        required
                        value={values.email}
                        onChange={set('email')}
                        errors={errors.email}
                    />
                    <TextField
                        name="password"
                        label="Contraseña"
                        type="password"
                        autoComplete="current-password"
                        required
                        value={values.password}
                        onChange={set('password')}
                        errors={errors.password}
                    />

                    <Button type="submit" variant="primary" className="w-full" disabled={login.isPending}>
                        {login.isPending ? 'Entrando…' : 'Entrar'}
                    </Button>
                </form>
            </div>
        </main>
    );
}
