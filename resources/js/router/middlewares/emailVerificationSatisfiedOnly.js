/**
 * Allows the user to access the resource only if its email satisfies the verification requirement
 */
export default async function emailVerificationSatisfiedOnly({ stores }) {
    const { user } = stores

    if (! user.emailVerificationSatisfied) {
        return { name: 'verify' }
    }

    return true
}