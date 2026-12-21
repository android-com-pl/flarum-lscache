import app from 'flarum/forum/app';

let csrfPromise: Promise<void> | null = null;

export default async () => {
  if (app.session.user) {
    return;
  }

  if (!csrfPromise) {
    csrfPromise = app
      .request<null>({
        method: 'GET',
        url: `${app.forum.attribute('apiUrl')}/lscache-csrf`,
        background: true,
        errorHandler: () => {},
      })
      .then(
        () => undefined,
        () => undefined
      )
      .finally(() => {
        csrfPromise = null;
      });
  }

  return csrfPromise;
};
