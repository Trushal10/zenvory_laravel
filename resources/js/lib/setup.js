/** The wizard's route. Exported so the router, the shells and the wizard agree on one string. */
export const SETUP_PATH = '/admin/setup';

/** The server sends setup_completed as 0/1, like the rest of its flags. */
export const isSetupDone = (workspace) => Number(workspace?.setup_completed) === 1;
