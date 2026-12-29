import { encode, PaymentOptions } from 'bysquare/pay';
import QRCode from 'qrcode';

export interface PaymentInstructionsData {
    iban?: string | null;
    swift?: string | null;
    holder?: string | null;
    variable_symbol?: string | null;
    amount?: number | string | null;
    note?: string | null;
}

export function buildPayBySquareString(payment: PaymentInstructionsData | null | undefined): string | null {
    if (!payment?.iban) return null;

    const iban = String(payment.iban).replace(/\s+/g, '').toUpperCase();
    const amount = Number(payment.amount ?? 0);
    if (!iban || !Number.isFinite(amount) || amount <= 0) return null;

    try {
        return encode({
            payments: [
                {
                    type: PaymentOptions.PaymentOrder,
                    amount: Math.round(amount * 100) / 100,
                    bankAccounts: [
                        {
                            iban,
                            ...(payment.swift ? { bic: String(payment.swift).replace(/\s+/g, '').toUpperCase() } : {}),
                        },
                    ],
                    currencyCode: 'EUR',
                    beneficiary: { name: String(payment.holder || 'Gajdoš Gabriel - Reprezent').slice(0, 70) },
                    ...(payment.variable_symbol ? { variableSymbol: String(payment.variable_symbol).replace(/\D/g, '').slice(0, 10) } : {}),
                    ...(payment.note ? { paymentNote: String(payment.note).slice(0, 140) } : {}),
                },
            ],
        });
    } catch {
        return null;
    }
}

export async function generatePayBySquareSvg(payment: PaymentInstructionsData | null | undefined): Promise<string | null> {
    const payload = buildPayBySquareString(payment);
    if (!payload) return null;

    try {
        return await QRCode.toString(payload, {
            type: 'svg',
            margin: 1,
            width: 168,
            errorCorrectionLevel: 'M',
        });
    } catch {
        return null;
    }
}
