"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { type FormEvent, useEffect, useState } from "react";
import { useAuth } from "@/lib/auth-context";
import type { ApiError } from "@/types/auth";

export default function ConnexionPage() {
  const router = useRouter();
  const { user, loading, login } = useAuth();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");
  const [resetDone, setResetDone] = useState(false);

  // window.location rather than useSearchParams: no Suspense boundary needed on this static page.
  useEffect(() => {
    setResetDone(new URLSearchParams(window.location.search).get("reset") === "1");
  }, []);

  useEffect(() => {
    if (!loading && user) router.replace("/dashboard");
  }, [user, loading, router]);

  async function handleSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setError("");
    setPending(true);

    const fd = new FormData(e.currentTarget);

    try {
      await login(fd.get("email") as string, fd.get("password") as string);
      router.push("/dashboard");
    } catch (err) {
      setError((err as ApiError).message ?? "Identifiants incorrects.");
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="min-h-full flex items-center justify-center px-4 py-16">
      <div className="w-full max-w-md">
        <div className="text-center mb-8">
          <h1 className="text-3xl font-bold text-ink mb-2">Connexion</h1>
          <p className="text-subtle">Bon retour sur Expat Inclusion</p>
        </div>

        <div className="bg-card rounded-2xl shadow-sm border border-line p-8">
          {resetDone && !error && (
            <div
              role="status"
              className="mb-6 p-3 bg-primary-light text-primary text-sm rounded-lg"
            >
              Mot de passe modifié. Connectez-vous avec votre nouveau mot de passe.
            </div>
          )}
          {error && (
            <div role="alert" className="mb-6 p-3 bg-danger/10 text-danger text-sm rounded-lg">
              {error}
            </div>
          )}

          <form onSubmit={handleSubmit} noValidate className="space-y-5">
            <div>
              <label htmlFor="email" className="block text-sm font-medium text-ink mb-1.5">
                Adresse email
              </label>
              <input
                id="email"
                name="email"
                type="email"
                autoComplete="email"
                required
                className="w-full px-4 py-2.5 rounded-xl border border-line bg-white text-ink placeholder:text-subtle focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
                placeholder="Votre adresse email"
              />
            </div>

            <div>
              <div className="flex justify-between items-center mb-1.5">
                <label htmlFor="password" className="block text-sm font-medium text-ink">
                  Mot de passe
                </label>
                <Link href="/mot-de-passe-oublie" className="text-xs text-primary hover:underline">
                  Mot de passe oublié ?
                </Link>
              </div>
              <input
                id="password"
                name="password"
                type="password"
                autoComplete="current-password"
                required
                className="w-full px-4 py-2.5 rounded-xl border border-line bg-white text-ink placeholder:text-subtle focus:outline-none focus:ring-2 focus:ring-primary/40 focus:border-primary"
                placeholder="Votre mot de passe"
              />
            </div>

            <button
              type="submit"
              disabled={pending}
              className="w-full py-3 px-6 bg-primary text-white font-semibold rounded-xl hover:bg-primary-dark transition-colors disabled:opacity-60"
            >
              {pending ? "Connexion…" : "Se connecter"}
            </button>
          </form>

          <p className="mt-6 text-center text-sm text-subtle">
            Pas encore de compte ?{" "}
            <Link href="/inscription" className="text-primary font-medium hover:underline">
              Créer un compte
            </Link>
          </p>
        </div>
      </div>
    </div>
  );
}
