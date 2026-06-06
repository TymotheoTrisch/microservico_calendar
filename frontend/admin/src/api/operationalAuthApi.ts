import axios, { AxiosError } from 'axios';
import { z } from 'zod';

const baseURL = import.meta.env.VITE_OPERATIONAL_API_BASE_URL ?? '/api';

const operationalTokenResponseSchema = z.object({
  data: z.object({
    token: z.string(),
    expires_at: z.string(),
    auth_mode: z.literal('trusted_application_user'),
    consumer: z.object({
      consumer_id: z.string(),
      source_system: z.string(),
    }),
    user: z.object({
      email: z.string(),
      name: z.string().nullable().optional(),
      calendar_account_id: z.string(),
      calendar_access_profile: z.string(),
    }),
    scopes: z.array(z.string()),
    operations: z.array(z.string()),
  }),
});

const operationalMeResponseSchema = z.object({
  data: z.object({
    auth_mode: z.string(),
    subject_type: z.string(),
    source_system: z.string(),
    consumer: z.object({
      consumer_id: z.string(),
    }),
  }),
});

export type OperationalUserTokenResult = z.infer<typeof operationalTokenResponseSchema>['data'] & {
  assertionUsername: string;
};

type ExchangeInput = {
  credentialId: string;
  clientSecret: string;
  sourceSystem: 'home_office' | 'calendar_global';
  idToken: string;
  assertionUsername: string;
};

export async function exchangeOperationalUserToken(input: ExchangeInput): Promise<OperationalUserTokenResult> {
  try {
    const response = await axios.post(`${baseURL}/auth/token`, {
      grant_type: 'trusted_application_user',
      credential_id: input.credentialId,
      client_secret: input.clientSecret,
      source_system: input.sourceSystem,
      user_assertion: {
        provider: 'microsoft_entra',
        token_type: 'id_token',
        token: input.idToken,
      },
      context: {
        purpose: 'admin_operational_token_test',
      },
    }, {
      headers: { Accept: 'application/json' },
      timeout: 15000,
    });
    const token = operationalTokenResponseSchema.parse(response.data).data;

    const meResponse = await axios.get(`${baseURL}/auth/me`, {
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${token.token}`,
        'X-Source-System': input.sourceSystem,
      },
      timeout: 10000,
    });
    const me = operationalMeResponseSchema.parse(meResponse.data).data;

    if (
      me.auth_mode !== 'trusted_application_user'
      || me.subject_type !== 'calendar_account'
      || me.consumer.consumer_id !== token.consumer.consumer_id
      || me.source_system !== input.sourceSystem
    ) {
      throw new Error('O token emitido nao passou na validacao operacional da sessao.');
    }

    return { ...token, assertionUsername: input.assertionUsername };
  } catch (error) {
    if (error instanceof AxiosError && error.response?.data) {
      const payload = error.response.data as Record<string, unknown>;
      const message = typeof payload.message === 'string' ? payload.message : 'Falha ao emitir token operacional.';
      const code = typeof payload.error_code === 'string' ? payload.error_code : null;
      const requestId = typeof payload.request_id === 'string' ? payload.request_id : null;
      throw new Error([message, code, requestId ? `request_id ${requestId}` : null].filter(Boolean).join(' / '));
    }

    throw error;
  }
}

export function swaggerUrl(): string {
  if (import.meta.env.VITE_SWAGGER_URL) {
    return import.meta.env.VITE_SWAGGER_URL;
  }

  return new URL('/swagger', window.location.origin).toString();
}
