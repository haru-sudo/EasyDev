// Team helper bot. Runs in HTTP mode so EasyDev's simulated Slack can talk to it.
const { App } = require('@slack/bolt');

const app = new App({
  token: process.env.SLACK_BOT_TOKEN,
  signingSecret: process.env.SLACK_SIGNING_SECRET,
});

const duty = ['Alex', 'Sam', 'Jordan', 'Riley'];

app.message(/hello|hi|こんにちは/i, async ({ message, say }) => {
  await say(`Hello, <@${message.user}>!`);
});

app.command('/duty', async ({ ack, respond }) => {
  await ack();
  const week = Math.floor(Date.now() / (7 * 24 * 3600 * 1000));
  await respond({
    response_type: 'in_channel',
    blocks: [
      { type: 'section', text: { type: 'mrkdwn', text: `*This week's duty*: ${duty[week % duty.length]}` } },
      { type: 'actions', elements: [{ type: 'button', text: { type: 'plain_text', text: 'Got it!' }, action_id: 'duty_ok', value: 'ok' }] },
    ],
  });
});

app.action('duty_ok', async ({ ack, body, say }) => {
  await ack();
  await say(`Thanks, <@${body.user.id}>!`);
});

(async () => {
  await app.start(Number(process.env.PORT || 3000));
  console.log('bot is running');
})();
