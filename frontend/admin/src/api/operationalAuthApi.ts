import { httpClient } from './httpClient';
import { toAdminApiException } from './apiErrors';
import { z } from 'zod';

const operationalTokenResponseSchema = z.object({
  data: z.object({
    token: z.string(),
    expires_at: z.string(),
    auth_mode: z.literal('trusted_application_user'),
    assertion_username: z.string().nullable().optional(),
    validated: z.boolean(),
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

export type OperationalUserTokenResult = z.infer<typeof operationalTokenResponseSchema>['data'] & {
  assertionUsername: string;
};

type ExchangeInput = {
  credentialId: string;
  clientSecret: string;
  sourceSystem?: string;
  idToken: string;
  assertionUsername: string;
};

export async function exchangeOperationalUserToken(input: ExchangeInput): Promise<OperationalUserTokenResult> {
  try {
    const response = await httpClient.post('/security/operational-token-test', {
      credential_id: input.credentialId.trim(),
      client_secret: input.clientSecret.trim(),
      ...(input.sourceSystem ? { source_system: input.sourceSystem } : {}),
      user_assertion: {
        provider: 'microsoft_entra',
        token_type: 'id_token',
        token: input.idToken,
      },
      context: {
        purpose: 'admin_operational_token_test',
      },
      assertion_username: input.assertionUsername,
    });
    const token = operationalTokenResponseSchema.parse(response.data).data;

    if (!token.validated || (input.sourceSystem !== undefined && token.consumer.source_system !== input.sourceSystem)) {
      throw new Error('O token emitido nao passou na validacao operacional da sessao.');
    }

    return { ...token, assertionUsername: token.assertion_username ?? input.assertionUsername };
  } catch (error) {
    throw toAdminApiException(error);
  }
}

export function swaggerUrl(): string {
  const configuredUrl = import.meta.env.VITE_SWAGGER_URL?.trim();

  if (configuredUrl) {
    return new URL(configuredUrl, window.location.origin).toString();
  }

  return new URL('/swagger/', window.location.origin).toString();
}
