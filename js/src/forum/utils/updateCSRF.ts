import app from 'flarum/forum/app';

export default async () => {
  if (app.session.user) {
    return;
  }

  // Cached guest pages may carry a stale CSRF token; Flarum updates `app.session.csrfToken` from the response header.
  await app
    .request<null>({
      method: 'GET',
      url: `${app.forum.attribute('apiUrl')}/lscache-csrf`,
      background: true,
      errorHandler: () => {},
    })
    .catch(() => {});
};
