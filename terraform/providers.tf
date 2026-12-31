terraform {
  required_version = ">= 1.11.0, < 2.0.0"

  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "~> 6.0"
    }
  }

  backend "s3" {
    bucket       = "zentra-terraform-state-349152668329-ap-southeast-1"
    key          = "zentra/production/terraform.tfstate"
    region       = "ap-southeast-1"
    profile      = "zentra"
    encrypt      = true
    use_lockfile = true
  }
}

provider "aws" {
  region  = var.aws_region
  profile = "zentra"
}
