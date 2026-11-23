# CI/CD Pipeline Setup Guide

> **Out of date for deploys.** This guide was written for deploying to Dokku. Production now runs on Render, which builds its own image from the `Dockerfile` and doesn't use the GHCR images built here; see [`deployment.md`](deployment.md). The CI checks that gate a merge are described in [`releasing.md`](releasing.md).

This guide covers setting up the GitHub Actions pipeline for building and deploying Docker images.

## Prerequisites

- GitHub repository access with admin permissions
- Slack workspace access to create webhooks
- DigitalOcean account with Dokku instance (for deployment, covered in #32)

## Step 1: Setup Official Slack GitHub App

### Install the GitHub App in Slack

1. Go to: https://slack.com/apps/A0F7YS2SZ-github
2. Click "Add to Slack"
3. Select your workspace
4. Click "Allow"
5. The bot will be added to your workspace

### Subscribe to Build Notifications

1. In Slack, go to your `#deployments` channel (or create one)
2. Run: `/github subscribe ShaneRich5/payup check-runs`
   - This subscribes to GitHub Actions workflow runs
3. Run: `/github subscribe ShaneRich5/payup pulls`
   - (Optional) Also subscribe to PR updates

### Configure Event Preferences (Optional)

1. In Slack, run: `/github settings`
2. Customize which events trigger notifications:
   - Only show failures: `/github subscribe ShaneRich5/payup check-runs --failures`
   - Show all statuses: `/github subscribe ShaneRich5/payup check-runs`

### How It Works

The official GitHub app will automatically post to your channel with:
- Build status (✅ success or ❌ failure)
- Commit information
- Build logs link
- Branch information

## Step 2: Enable Container Registry Push

The GitHub Actions workflow uses `secrets.GITHUB_TOKEN` which is automatically available, so no additional setup is needed for pushing to GitHub Container Registry (GHCR).

### Verify GHCR Access

1. Go to your repository → Packages
2. You should see the built images appearing here once the workflow runs
3. Images are automatically tagged with:
   - Branch name: `ghcr.io/ShaneRich5/payup:main`
   - Commit SHA: `ghcr.io/ShaneRich5/payup:main-abc123def`

## Step 3: Test the Build Pipeline

### Trigger a Build

1. Make a commit and push to `main` or `staging` branch
2. Go to repository → Actions
3. Click on "build-images" workflow
4. You should see the build running

### Monitor the Build

- Build logs are available in the Actions tab
- Once complete, you'll receive a Slack notification with:
  - Build status (✅ success or ❌ failure)
  - Branch and commit information
  - Docker image tags
  - Link to build logs

## Step 4: Image Tagging Strategy

The workflow automatically tags images with:

| Tag | Example | Use Case |
|-----|---------|----------|
| Branch | `main`, `staging` | Latest build on branch |
| Commit SHA | `main-a1b2c3d` | Specific commit |
| Semantic Version | `1.0.0`, `1.0` | Release tags (if applicable) |

## Troubleshooting

### Build Failed

1. Check the build logs in GitHub Actions
2. Common issues:
   - Node dependencies: Ensure `npm ci` completes
   - PHP dependencies: Check `composer.json` for conflicts
   - Missing environment files: Ensure `.env` is not required during build

### Slack Notifications Not Appearing

1. Verify `SLACK_WEBHOOK_URL` secret is set correctly
2. Check the webhook URL hasn't expired (regenerate if needed)
3. Ensure the target Slack channel exists and the webhook has access

### Image Not Pushed to GHCR

1. Verify repository has public packages enabled
2. Check GitHub Actions permissions: Settings → Actions → General → Workflow permissions
3. Ensure `write` permission on `packages`

## Next Steps

After confirming builds are working:
- Continue with #32: Configure Dokku deployment
- Set up #33: Staging environment
- Document in #35: Runbooks and procedures

## Related Issues

- #31: Setup GitHub Actions workflow for building Docker images (this issue)
- #32: Configure Dokku deployment integration
- #33: Setup staging environment on Dokku
- #34: Configure GitHub Secrets and environment variables
- #35: Document deployment process and runbooks
