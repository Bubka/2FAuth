/**
 * Allows the user to access the resource only if its email is verified
 */
export default async function verifiedOnly({ stores }) {
    const { user } = stores

    if (! user.isVerified) {
        return { name: 'verify' }
    }

    return true
}