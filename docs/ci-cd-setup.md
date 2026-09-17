# CI/CD Pipeline Setup Guide

This guide covers setting up the GitHub Actions pipeline for building and deploying Docker images.

## Prerequisites

- GitHub repository access with admin permissions
- Slack workspace access to create webhooks
- DigitalOcean account with Dokku instance (for deployment, covered in #32)

## Step 1: Setup Slack Webhook for Build Notifications

### Create a Slack Webhook

1. Go to your Slack workspace settings: https://api.slack.com/apps
2. Click "Create New App" → "From scratch"
3. Name: `PayUp CI/CD`
4. Choose your workspace
5. In the left sidebar, click "Incoming Webhooks"
6. Toggle "Activate Incoming Webhooks" to ON
7. Click "Add New Webhook to Workspace"
8. Select the channel where you want build notifications (e.g., `#deployments`)
9. Copy the Webhook URL

### Add Secret to GitHub

1. Go to your GitHub repository: https://github.com/ShaneRich5/payup
2. Settings → Secrets and variables → Actions
3. Click "New repository secret"
4. Name: `SLACK_WEBHOOK_URL`
5. Value: Paste the webhook URL from step 9 above
6. Click "Add secret"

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
