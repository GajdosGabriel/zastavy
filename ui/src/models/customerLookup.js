const CONTACT_FIELDS = ['name', 'email', 'phone'];

/**
 * Kontaktné údaje po vyhľadaní firmy podľa IČO.
 *
 * Zhoda z našej databázy prinesie aj kontakt. Register pozná len firmu, takže
 * to, čo človek napísal sám, ostáva. Maže sa iba kontakt, ktorý doplnilo
 * predchádzajúce vyhľadanie z databázy — patril inej firme.
 *
 * @param {Record<string, any>} current údaje vo formulári
 * @param {Record<string, any>} found odpoveď vyhľadávania
 * @param {boolean} fromDatabase
 * @param {Record<string, string> | null} previous kontakt doplnený z databázy minule
 */
export function contactAfterLookup(current, found, fromDatabase, previous = null) {
    return Object.fromEntries(CONTACT_FIELDS.map((field) => {
        if (fromDatabase) return [field, found[field] || ''];

        const value = current[field] ?? '';

        return [field, previous && value === previous[field] ? '' : value];
    }));
}
