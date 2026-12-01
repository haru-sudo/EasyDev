// Preloaded with NODE_OPTIONS=--require so every @slack/web-api client talks to the mock.
'use strict';
const Module = require('module');
const MOCK = process.env.EASYDEV_SLACK_API_URL || 'http://localhost:3999/api/';
const originalLoad = Module._load;
const patched = new WeakSet();

Module._load = function (request, parent, isMain) {
  const exp = originalLoad.apply(this, arguments);
  if (request === '@slack/web-api' && exp && exp.WebClient && !patched.has(exp)) {
    const Original = exp.WebClient;
    class MockedWebClient extends Original {
      constructor(token, options) {
        super(token || 'xoxb-easydev-mock', { ...(options || {}), slackApiUrl: MOCK });
      }
    }
    try {
      Object.defineProperty(exp, 'WebClient', { value: MockedWebClient, configurable: true, writable: true, enumerable: true });
    } catch (e) {
      console.warn('[easydev] could not redirect Slack API calls to the mock:', e && e.message);
    }
    patched.add(exp);
  }
  return exp;
};
