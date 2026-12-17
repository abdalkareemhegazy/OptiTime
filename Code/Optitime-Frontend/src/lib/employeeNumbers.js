/**
 * Employee numbers: what a teacher or any other employee signs in with
 * besides the e-mail ("EMP-000123"). The server issues the next one when none
 * is given, keeps them in capitals, and refuses one that reads like anybody's
 * username or university number.
 */

export const EMPLOYEE_NUMBER_PATTERN = /^[A-Z0-9][A-Z0-9-]{2,19}$/
